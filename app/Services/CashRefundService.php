<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\ProviderWalletTransaction;
use App\Models\User;
use App\Support\AuditContext;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CashRefundService
{
    public function __construct(private MarketplaceNotifier $notifier) {}

    public function record(
        Order $order,
        User $admin,
        int $amountMinor,
        int $commissionableAmountMinor,
        string $reason,
        string $idempotencyKey,
    ): PaymentRefund {
        if ($amountMinor <= 0 || $commissionableAmountMinor < 0 || $commissionableAmountMinor > $amountMinor) {
            throw new BookingException('Enter a valid refund and commissionable service amount.');
        }

        $created = false;

        try {
            $refund = DB::transaction(function () use ($order, $admin, $amountMinor, $commissionableAmountMinor, $reason, $idempotencyKey, &$created) {
                $order = Order::query()->lockForUpdate()->findOrFail($order->id);
                $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();

                if (! $payment) {
                    throw new BookingException('This order has no recorded payment to refund.');
                }

                $existing = PaymentRefund::query()
                    ->where('payment_id', $payment->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    if (
                        (int) $existing->created_by_admin_id === (int) $admin->id
                        && Money::toMinor((string) $existing->amount) === $amountMinor
                        && Money::toMinor((string) $existing->commissionable_amount) === $commissionableAmountMinor
                        && $existing->reason === $reason
                    ) {
                        return $existing;
                    }

                    throw new BookingException('This refund reference was already used for a different transaction.');
                }

                if ($payment->method !== 'cash' || ! in_array($payment->status, ['paid', 'partially_refunded'], true)) {
                    throw new BookingException('Only a recorded cash payment can be refunded in this workflow.');
                }

                $hasResolvedDispute = Dispute::query()
                    ->where('order_id', $order->id)
                    ->where('status', 'resolved')
                    ->lockForUpdate()
                    ->first() !== null;

                if ($order->status !== OrderStatus::Cancelled && ! $hasResolvedDispute) {
                    throw new BookingException('A refund requires a cancelled order or a resolved dispute.');
                }

                $paymentAmountMinor = Money::toMinor((string) $payment->amount);
                $previousRefundMinor = Money::toMinor((string) PaymentRefund::query()
                    ->where('payment_id', $payment->id)
                    ->sum('amount'));

                if ($amountMinor > $paymentAmountMinor - $previousRefundMinor) {
                    throw new BookingException('The total refund cannot exceed the remaining paid amount.');
                }

                $serviceAmount = (string) DB::table('order_items')
                    ->where('order_id', $order->id)
                    ->selectRaw('COALESCE(SUM(quantity * unit_price_snapshot), 0) as service_amount')
                    ->value('service_amount');
                $commissionableBaseMinor = max(
                    0,
                    Money::toMinor($serviceAmount) - Money::toMinor((string) $order->discount_amount),
                );
                $previousCommissionableMinor = Money::toMinor((string) PaymentRefund::query()
                    ->where('payment_id', $payment->id)
                    ->sum('commissionable_amount'));

                if ($commissionableAmountMinor > $commissionableBaseMinor - $previousCommissionableMinor) {
                    throw new BookingException('The commissionable refund cannot exceed the remaining service amount after discounts.');
                }

                $previousCommissionReversedMinor = Money::toMinor((string) PaymentRefund::query()
                    ->where('payment_id', $payment->id)
                    ->sum('commission_reversed_amount'));
                $commissionableTotalMinor = $previousCommissionableMinor + $commissionableAmountMinor;
                $commissionReversalTargetMinor = Money::percentOf(
                    $commissionableTotalMinor,
                    (string) $order->commission_rate_snapshot,
                );
                $commissionReversalMinor = $commissionReversalTargetMinor - $previousCommissionReversedMinor;

                if ($commissionReversalMinor < 0) {
                    throw new BookingException('The commission reversal is inconsistent with previous refunds.');
                }

                AuditContext::set($admin, 'Cash refund recorded');
                $refund = PaymentRefund::forceCreate([
                    'payment_id' => $payment->id,
                    'created_by_admin_id' => $admin->id,
                    'amount' => Money::fromMinor($amountMinor),
                    'commissionable_amount' => Money::fromMinor($commissionableAmountMinor),
                    'commission_reversed_amount' => Money::fromMinor($commissionReversalMinor),
                    'idempotency_key' => $idempotencyKey,
                    'reason' => $reason,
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

                $totalRefundedMinor = $previousRefundMinor + $amountMinor;
                $payment->forceFill([
                    'status' => $totalRefundedMinor === $paymentAmountMinor ? 'refunded' : 'partially_refunded',
                    'refunded_at' => $totalRefundedMinor === $paymentAmountMinor ? now() : null,
                ])->save();

                $created = true;

                return $refund;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = PaymentRefund::query()
                ->where('idempotency_key', $idempotencyKey)
                ->whereHas('payment', fn ($query) => $query->where('order_id', $order->id))
                ->first();

            if ($existing) {
                if (
                    (int) $existing->created_by_admin_id === (int) $admin->id
                    && Money::toMinor((string) $existing->amount) === $amountMinor
                    && Money::toMinor((string) $existing->commissionable_amount) === $commissionableAmountMinor
                    && $existing->reason === $reason
                ) {
                    return $existing;
                }

                throw new BookingException('This refund reference was already used for a different transaction.');
            }

            throw $e;
        }

        if ($created) {
            $freshOrder = Order::query()->with('customer')->findOrFail($order->id);
            $this->notifier->refundRecorded($freshOrder, $refund->amount);
        }

        return $refund;
    }
}
