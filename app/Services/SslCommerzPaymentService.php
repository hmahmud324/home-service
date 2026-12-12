<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use UnexpectedValueException;

class SslCommerzPaymentService
{
    public function __construct(private SslCommerzGateway $gateway) {}

    public function isAvailable(): bool
    {
        return $this->gateway->isConfigured()
            && config('marketplace.currency') === 'BDT';
    }

    public function startCheckout(Order $order, User $customer): string
    {
        $this->gateway->assertConfigured();

        $setup = DB::transaction(function () use ($order, $customer) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ((int) $lockedOrder->customer_id !== (int) $customer->id) {
                throw new BookingException('This is not your order.');
            }

            if ($lockedOrder->payment_method !== 'sslcommerz' || $lockedOrder->status !== OrderStatus::Pending) {
                throw new BookingException('This order is not awaiting an online payment.');
            }

            $payment = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->first();

            if (! $payment || $payment->method !== 'sslcommerz') {
                throw new BookingException('The online payment record for this order is unavailable.');
            }

            if ($payment->status !== 'pending') {
                throw new BookingException('This order already has a confirmed payment.');
            }

            if ($payment->currency !== 'BDT') {
                throw new BookingException('SSLCOMMERZ payments are currently available only in BDT.');
            }

            $amountMinor = Money::toMinor((string) $payment->amount);

            if (
                $amountMinor < Money::toMinor((string) config('sslcommerz.minimum_amount'))
                || $amountMinor > Money::toMinor((string) config('sslcommerz.maximum_amount'))
            ) {
                throw new BookingException('This order amount is outside SSLCOMMERZ payment limits. Choose cash payment or contact support.');
            }

            $expiresAt = $lockedOrder->created_at->copy()->addMinutes((int) config('sslcommerz.hold_minutes'));

            if ($expiresAt->isPast()) {
                throw new BookingException('The 15-minute payment window has expired. This order will be cancelled shortly.');
            }

            $existing = PaymentAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($existing) {
                if ($existing->expires_at->isPast()) {
                    $existing->forceFill(['status' => 'expired'])->save();
                } elseif ($existing->checkout_url) {
                    return ['attempt_id' => $existing->id, 'checkout_url' => $existing->checkout_url];
                } else {
                    throw new BookingException('Online payment setup is already in progress. Try again in a moment.');
                }
            }

            $attempt = PaymentAttempt::forceCreate([
                'payment_id' => $payment->id,
                'gateway' => 'sslcommerz',
                'transaction_id' => Str::upper(Str::random(28)),
                'status' => 'pending',
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'expires_at' => $expiresAt,
            ]);

            return ['attempt_id' => $attempt->id, 'checkout_url' => null];
        });

        if ($setup['checkout_url']) {
            return $setup['checkout_url'];
        }

        $attempt = PaymentAttempt::query()->with('payment.order.customer', 'payment.order.items')->findOrFail($setup['attempt_id']);
        $order = $attempt->payment->order;
        $snapshot = $order->address_snapshot ?? [];
        $names = $order->items->pluck('service_name')->unique()->take(3)->implode(', ');

        try {
            $response = $this->gateway->createSession([
                'tran_id' => $attempt->transaction_id,
                'success_url' => route('payments.sslcommerz.success'),
                'fail_url' => route('payments.sslcommerz.fail'),
                'cancel_url' => route('payments.sslcommerz.cancel'),
                'ipn_url' => route('payments.sslcommerz.ipn'),
                'total_amount' => (string) $attempt->amount,
                'currency' => $attempt->currency,
                'shipping_method' => 'NO',
                'product_name' => $names !== '' ? $names : 'Home service',
                'product_category' => 'Home services',
                'product_profile' => 'non-physical-goods',
                'cus_name' => $order->customer->name,
                'cus_email' => $order->customer->email,
                'cus_add1' => $snapshot['address_line'],
                'cus_city' => $snapshot['area'],
                'cus_country' => 'Bangladesh',
                'cus_phone' => $snapshot['contact_phone'],
            ]);
        } catch (RequestException|ConnectionException|UnexpectedValueException) {
            $this->markAttemptFailed($attempt);
            Log::warning('SSLCOMMERZ checkout initiation failed.', [
                'order_id' => $order->id,
                'payment_attempt_id' => $attempt->id,
            ]);

            throw new BookingException('Could not start SSLCOMMERZ checkout. Your booking is held for up to 15 minutes; retry payment from the order page.');
        }

        $checkoutUrl = $response['GatewayPageURL'] ?? null;

        if (($response['status'] ?? null) !== 'SUCCESS' || ! is_string($checkoutUrl) || ! $this->gateway->isAllowedCheckoutUrl($checkoutUrl)) {
            $this->markAttemptFailed($attempt);
            Log::warning('SSLCOMMERZ returned an unusable checkout response.', [
                'order_id' => $order->id,
                'payment_attempt_id' => $attempt->id,
            ]);

            throw new BookingException('SSLCOMMERZ could not start checkout. Your booking is held for up to 15 minutes; retry payment from the order page.');
        }

        DB::transaction(function () use ($attempt, $order, $checkoutUrl, $response) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();
            $lockedAttempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($lockedOrder->status !== OrderStatus::Pending || $lockedAttempt->status !== 'pending') {
                throw new BookingException('This booking is no longer waiting for online payment.');
            }

            $lockedAttempt->forceFill([
                'checkout_url' => $checkoutUrl,
                'safe_response' => $this->safeResponse($response),
            ])->save();
        });

        return $checkoutUrl;
    }

    public function confirm(string $transactionId, string $validationId): Order
    {
        $attempt = PaymentAttempt::query()
            ->where('transaction_id', $transactionId)
            ->with('payment.order')
            ->first();

        if (! $attempt || trim($validationId) === '') {
            throw new BookingException('The payment response could not be matched to an order.');
        }

        try {
            $validation = $this->gateway->validateTransaction($validationId);
        } catch (RequestException|ConnectionException|UnexpectedValueException) {
            throw new BookingException('SSLCOMMERZ could not verify this payment yet. Refresh the order page in a moment.');
        }

        $reportedCurrency = $validation['currency_type'] ?? $validation['currency'] ?? null;
        $reportedAmount = $validation['amount'] ?? null;

        if (
            ($validation['status'] ?? null) !== 'VALID'
            || ($validation['tran_id'] ?? null) !== $attempt->transaction_id
            || ($validation['val_id'] ?? null) !== $validationId
            || ! is_string($reportedCurrency)
            || $reportedCurrency !== $attempt->currency
            || ! is_string($reportedAmount)
            || Money::toMinor($reportedAmount) !== Money::toMinor((string) $attempt->amount)
            || ! is_string($validation['bank_tran_id'] ?? null)
            || trim($validation['bank_tran_id']) === ''
        ) {
            Log::warning('SSLCOMMERZ validation did not match the stored payment attempt.', [
                'payment_attempt_id' => $attempt->id,
            ]);

            throw new BookingException('SSLCOMMERZ could not verify the payment details. Contact support if money was deducted.');
        }

        return DB::transaction(function () use ($attempt, $validation, $validationId) {
            $order = Order::query()->lockForUpdate()->findOrFail($attempt->payment->order_id);
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->firstOrFail();
            $lockedAttempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($lockedAttempt->status === 'paid' && $lockedAttempt->validation_id === $validationId) {
                return $order;
            }

            if (! in_array($payment->status, ['pending', 'paid', 'partially_refunded', 'refunded'], true)) {
                throw new BookingException('This payment can no longer be applied. Contact support if money was deducted.');
            }

            $isDuplicateCapture = $payment->status !== 'pending'
                && $payment->gateway_validation_id !== $validationId;

            if (! $isDuplicateCapture) {
                $payment->forceFill([
                    'status' => 'paid',
                    'gateway_reference' => $validation['bank_tran_id'],
                    'gateway_validation_id' => $validationId,
                    'paid_at' => now(),
                ])->save();
            }

            $lockedAttempt->forceFill([
                'status' => 'paid',
                'validation_id' => $validationId,
                'bank_transaction_id' => $validation['bank_tran_id'],
                'paid_at' => now(),
                'safe_response' => $this->safeResponse($validation),
            ])->save();

            if ($isDuplicateCapture) {
                $capturedTotalMinor = Money::toMinor((string) PaymentAttempt::query()
                    ->where('payment_id', $payment->id)
                    ->where('status', 'paid')
                    ->sum('amount'));
                $refundedTotalMinor = Money::toMinor((string) PaymentRefund::query()
                    ->where('payment_id', $payment->id)
                    ->sum('amount'));

                $payment->forceFill([
                    'status' => $refundedTotalMinor === 0
                        ? 'paid'
                        : ($refundedTotalMinor >= $capturedTotalMinor ? 'refunded' : 'partially_refunded'),
                    'refunded_at' => $refundedTotalMinor >= $capturedTotalMinor && $refundedTotalMinor > 0 ? $payment->refunded_at : null,
                ])->save();
            }

            if ($lockedAttempt->expires_at->isPast() || $order->status !== OrderStatus::Pending || $isDuplicateCapture) {
                Log::critical('SSLCOMMERZ reported a late or duplicate capture requiring admin reconciliation.', [
                    'order_id' => $order->id,
                    'payment_attempt_id' => $lockedAttempt->id,
                    'duplicate_capture' => $isDuplicateCapture,
                ]);
            }

            PaymentAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('id', '!=', $lockedAttempt->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled', 'updated_at' => now()]);

            return $order;
        });
    }

    private function markAttemptFailed(PaymentAttempt $attempt): void
    {
        DB::transaction(function () use ($attempt) {
            $orderId = Payment::query()->whereKey($attempt->payment_id)->value('order_id');
            Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($attempt->payment_id)->lockForUpdate()->firstOrFail();
            $lockedAttempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($payment->status === 'pending' && $lockedAttempt->status === 'pending') {
                $lockedAttempt->forceFill(['status' => 'failed'])->save();
            }
        });
    }

    /** @param array<string, mixed> $response
     * @return array<string, string>
     */
    private function safeResponse(array $response): array
    {
        $safe = [];

        foreach (['status', 'tran_id', 'val_id', 'amount', 'currency', 'bank_tran_id', 'refund_ref_id'] as $key) {
            if (is_string($response[$key] ?? null)) {
                $safe[$key] = mb_substr($response[$key], 0, 120);
            }
        }

        return $safe;
    }
}
