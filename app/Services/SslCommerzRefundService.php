<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Dispute;
use App\Models\GatewayRefundAttempt;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\ProviderWalletTransaction;
use App\Models\User;
use App\Support\AuditContext;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class SslCommerzRefundService
{
    public function __construct(
        private SslCommerzGateway $gateway,
        private MarketplaceNotifier $notifier,
    ) {}

    public function initiate(
        Order $order,
        User $admin,
        int $paymentAttemptId,
        int $amountMinor,
        int $commissionableAmountMinor,
        string $reason,
        string $idempotencyKey,
    ): GatewayRefundAttempt {
        if ($amountMinor <= 0 || $commissionableAmountMinor < 0 || $commissionableAmountMinor > $amountMinor) {
            throw new BookingException('Enter a valid gateway refund and commissionable service amount.');
        }

        [$refundAttempt, $created] = DB::transaction(function () use ($order, $admin, $paymentAttemptId, $amountMinor, $commissionableAmountMinor, $reason, $idempotencyKey) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $payment = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->first();

            if (! $payment || $payment->method !== 'sslcommerz' || ! in_array($payment->status, ['paid', 'partially_refunded'], true)) {
                throw new BookingException('Only a confirmed SSLCOMMERZ payment can be refunded here.');
            }

            $paymentAttempt = PaymentAttempt::query()->where('payment_id', $payment->id)->whereKey($paymentAttemptId)->lockForUpdate()->first();

            if (! $paymentAttempt || $paymentAttempt->status !== 'paid' || ! $paymentAttempt->bank_transaction_id) {
                throw new BookingException('Choose a confirmed gateway transaction with a bank transaction ID.');
            }

            $this->ensureRefundEligible($lockedOrder);

            $existing = GatewayRefundAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (
                    (int) $existing->created_by_admin_id === (int) $admin->id
                    && (int) $existing->payment_attempt_id === (int) $paymentAttempt->id
                    && Money::toMinor((string) $existing->amount) === $amountMinor
                    && Money::toMinor((string) $existing->commissionable_amount) === $commissionableAmountMinor
                    && $existing->reason === $reason
                ) {
                    return [$existing, false];
                }

                throw new BookingException('This refund reference was already used for a different transaction.');
            }

            if (GatewayRefundAttempt::query()
                ->where('payment_attempt_id', $paymentAttempt->id)
                ->where('status', 'pending')
                ->exists()) {
                throw new BookingException('Reconcile the existing pending refund before requesting another refund for this gateway transaction.');
            }

            $refundedMinor = Money::toMinor((string) PaymentRefund::query()
                ->where('payment_attempt_id', $paymentAttempt->id)
                ->sum('amount'));
            $pendingMinor = Money::toMinor((string) GatewayRefundAttempt::query()
                ->where('payment_attempt_id', $paymentAttempt->id)
                ->where('status', 'pending')
                ->sum('amount'));
            $capturedMinor = Money::toMinor((string) $paymentAttempt->amount);

            if ($amountMinor > $capturedMinor - $refundedMinor - $pendingMinor) {
                throw new BookingException('The refund cannot exceed the remaining amount of this gateway transaction.');
            }

            $serviceAmount = (string) DB::table('order_items')
                ->where('order_id', $lockedOrder->id)
                ->selectRaw('COALESCE(SUM(quantity * unit_price_snapshot), 0) as service_amount')
                ->value('service_amount');
            $commissionableBaseMinor = max(0, Money::toMinor($serviceAmount) - Money::toMinor((string) $lockedOrder->discount_amount));
            $commissionableRefundedMinor = Money::toMinor((string) PaymentRefund::query()
                ->where('payment_id', $payment->id)
                ->sum('commissionable_amount'));
            $commissionablePendingMinor = Money::toMinor((string) GatewayRefundAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('status', 'pending')
                ->sum('commissionable_amount'));

            if ($commissionableAmountMinor > $commissionableBaseMinor - $commissionableRefundedMinor - $commissionablePendingMinor) {
                throw new BookingException('The commissionable refund cannot exceed the remaining service amount after discounts.');
            }

            $attempt = GatewayRefundAttempt::forceCreate([
                'payment_id' => $payment->id,
                'payment_attempt_id' => $paymentAttempt->id,
                'created_by_admin_id' => $admin->id,
                'idempotency_key' => $idempotencyKey,
                'amount' => Money::fromMinor($amountMinor),
                'commissionable_amount' => Money::fromMinor($commissionableAmountMinor),
                'reason' => $reason,
                'status' => 'pending',
            ]);

            return [$attempt, true];
        });

        if (! $created) {
            return $refundAttempt;
        }

        $paymentAttempt = $refundAttempt->paymentAttempt;

        try {
            $response = $this->gateway->initiateRefund(
                (string) $paymentAttempt->bank_transaction_id,
                (string) $refundAttempt->amount,
                $refundAttempt->reason,
                $refundAttempt->idempotency_key,
            );
        } catch (RequestException|ConnectionException|UnexpectedValueException) {
            Log::critical('SSLCOMMERZ refund initiation result is unknown; do not retry automatically.', [
                'gateway_refund_attempt_id' => $refundAttempt->id,
            ]);

            throw new BookingException('The gateway refund result is not yet known. Do not submit another refund; reconcile this attempt or contact support.');
        }

        $status = strtolower((string) ($response['status'] ?? ''));
        $refundAttempt->forceFill([
            'refund_reference' => is_string($response['refund_ref_id'] ?? null) ? $response['refund_ref_id'] : null,
            'safe_response' => $this->safeResponse($response),
            'status' => $status === 'failed' ? 'failed' : 'pending',
        ])->save();

        if ($status === 'failed') {
            throw new BookingException('SSLCOMMERZ rejected the refund request. Review the attempt before trying again.');
        }

        if (! $refundAttempt->refund_reference) {
            Log::critical('SSLCOMMERZ refund initiation did not return a refund reference.', [
                'gateway_refund_attempt_id' => $refundAttempt->id,
                'gateway_status' => $status,
            ]);

            throw new BookingException('The gateway accepted an unconfirmed refund request without a reference. Contact support before retrying.');
        }

        return $refundAttempt;
    }

    public function reconcile(GatewayRefundAttempt $refundAttempt, User $admin): GatewayRefundAttempt
    {
        $refundAttempt->loadMissing('paymentAttempt');

        if ($refundAttempt->status !== 'pending' || ! $refundAttempt->refund_reference) {
            throw new BookingException('This refund attempt has no pending gateway status to reconcile.');
        }

        try {
            $response = $this->gateway->refundStatus($refundAttempt->refund_reference);
        } catch (RequestException|ConnectionException|UnexpectedValueException) {
            throw new BookingException('SSLCOMMERZ could not return a refund status. The attempt remains pending.');
        }

        $status = strtolower((string) ($response['status'] ?? ''));

        if (
            (isset($response['refund_ref_id']) && $response['refund_ref_id'] !== $refundAttempt->refund_reference)
            || (isset($response['bank_tran_id']) && $response['bank_tran_id'] !== $refundAttempt->paymentAttempt->bank_transaction_id)
        ) {
            Log::critical('SSLCOMMERZ refund status did not match the stored refund attempt.', [
                'gateway_refund_attempt_id' => $refundAttempt->id,
            ]);

            throw new BookingException('The gateway refund status did not match this attempt. Contact support.');
        }

        if ($status === 'refunded') {
            return $this->recordConfirmedRefund($refundAttempt, $admin, $response);
        }

        if (in_array($status, ['cancelled', 'failed'], true)) {
            return $this->updatePendingAttempt($refundAttempt, [
                'status' => 'failed',
                'safe_response' => $this->safeResponse($response),
            ]);
        }

        return $this->updatePendingAttempt($refundAttempt, ['safe_response' => $this->safeResponse($response)]);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function recordConfirmedRefund(GatewayRefundAttempt $refundAttempt, User $admin, array $response): GatewayRefundAttempt
    {
        $created = false;
        $order = DB::transaction(function () use ($refundAttempt, $admin, $response, &$created) {
            $paymentId = $refundAttempt->payment_id;
            $orderId = Payment::query()->whereKey($paymentId)->value('order_id');
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
            $paymentAttempt = PaymentAttempt::query()->whereKey($refundAttempt->payment_attempt_id)->lockForUpdate()->firstOrFail();
            $lockedRefund = GatewayRefundAttempt::query()->lockForUpdate()->findOrFail($refundAttempt->id);

            if ($lockedRefund->status === 'succeeded') {
                return $order;
            }

            if ($lockedRefund->status !== 'pending') {
                throw new BookingException('This gateway refund attempt is no longer pending.');
            }

            $duplicate = PaymentRefund::query()
                ->where('gateway_refund_reference', $lockedRefund->refund_reference)
                ->first();

            if ($duplicate) {
                $lockedRefund->forceFill(['status' => 'succeeded', 'safe_response' => $this->safeResponse($response)])->save();

                return $order;
            }

            $previousCommissionableMinor = Money::toMinor((string) PaymentRefund::query()
                ->where('payment_id', $payment->id)
                ->sum('commissionable_amount'));
            $previousCommissionReversedMinor = Money::toMinor((string) PaymentRefund::query()
                ->where('payment_id', $payment->id)
                ->sum('commission_reversed_amount'));
            $commissionableTotalMinor = $previousCommissionableMinor + Money::toMinor((string) $lockedRefund->commissionable_amount);
            $commissionReversalMinor = Money::percentOf(
                $commissionableTotalMinor,
                (string) $order->commission_rate_snapshot,
            ) - $previousCommissionReversedMinor;

            if ($commissionReversalMinor < 0) {
                throw new BookingException('The commission reversal is inconsistent with previous refunds.');
            }

            AuditContext::set($admin, 'SSLCOMMERZ refund confirmed');
            $refund = PaymentRefund::forceCreate([
                'payment_id' => $payment->id,
                'payment_attempt_id' => $paymentAttempt->id,
                'created_by_admin_id' => $admin->id,
                'amount' => $lockedRefund->amount,
                'commissionable_amount' => $lockedRefund->commissionable_amount,
                'commission_reversed_amount' => Money::fromMinor($commissionReversalMinor),
                'idempotency_key' => $lockedRefund->idempotency_key,
                'gateway_refund_reference' => $lockedRefund->refund_reference,
                'reason' => $lockedRefund->reason,
            ]);

            if ($commissionReversalMinor > 0) {
                if ($order->provider_id === null) {
                    throw new BookingException('The order has no provider for a commission reversal.');
                }

                ProviderWalletTransaction::forceCreate([
                    'provider_id' => $order->provider_id,
                    'order_id' => $order->id,
                    'created_by_user_id' => $admin->id,
                    'type' => 'commission_refund',
                    'amount' => Money::fromMinor(-$commissionReversalMinor),
                    'currency' => $payment->currency,
                    'reference' => "payment-refund:{$refund->id}:commission-reversal",
                    'description' => "Commission reversed for refund on order {$order->order_number}",
                ]);
            }

            $refundTotalMinor = Money::toMinor((string) PaymentRefund::query()->where('payment_id', $payment->id)->sum('amount'));
            $capturedTotalMinor = Money::toMinor((string) PaymentAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('status', 'paid')
                ->sum('amount'));

            $payment->forceFill([
                'status' => $refundTotalMinor >= $capturedTotalMinor ? 'refunded' : 'partially_refunded',
                'refunded_at' => $refundTotalMinor >= $capturedTotalMinor ? now() : null,
            ])->save();

            $lockedRefund->forceFill([
                'status' => 'succeeded',
                'safe_response' => $this->safeResponse($response),
            ])->save();
            $created = true;

            return $order;
        });

        if ($created) {
            $this->notifier->refundRecorded($order->loadMissing('customer'), $refundAttempt->amount);
        }

        return $refundAttempt->refresh();
    }

    /** @param array<string, mixed> $attributes */
    private function updatePendingAttempt(GatewayRefundAttempt $refundAttempt, array $attributes): GatewayRefundAttempt
    {
        return DB::transaction(function () use ($refundAttempt, $attributes) {
            $orderId = Payment::query()->whereKey($refundAttempt->payment_id)->value('order_id');
            Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            Payment::query()->whereKey($refundAttempt->payment_id)->lockForUpdate()->firstOrFail();
            PaymentAttempt::query()->whereKey($refundAttempt->payment_attempt_id)->lockForUpdate()->firstOrFail();
            $lockedRefund = GatewayRefundAttempt::query()->lockForUpdate()->findOrFail($refundAttempt->id);

            if ($lockedRefund->status === 'pending') {
                $lockedRefund->forceFill($attributes)->save();
            }

            return $lockedRefund;
        });
    }

    private function ensureRefundEligible(Order $order): void
    {
        $hasResolvedDispute = Dispute::query()
            ->where('order_id', $order->id)
            ->where('status', 'resolved')
            ->lockForUpdate()
            ->exists();

        if ($order->status !== OrderStatus::Cancelled && ! $hasResolvedDispute) {
            throw new BookingException('A refund requires a cancelled order or a resolved dispute.');
        }
    }

    /** @param array<string, mixed> $response
     * @return array<string, string>
     */
    private function safeResponse(array $response): array
    {
        $safe = [];

        foreach (['status', 'refund_ref_id', 'bank_tran_id', 'trans_id', 'refund_amount', 'initiated_on', 'refunded_on'] as $key) {
            if (is_string($response[$key] ?? null)) {
                $safe[$key] = mb_substr($response[$key], 0, 120);
            }
        }

        return $safe;
    }
}
