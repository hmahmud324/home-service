<?php

namespace App\Services;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Enums\ProviderPayoutStatus;
use App\Exceptions\BookingException;
use App\Models\Order;
use App\Models\Provider;
use App\Models\ProviderPayout;
use App\Models\ProviderPayoutReturn;
use App\Models\User;
use App\Support\AuditContext;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ProviderPayoutService
{
    /**
     * @return array{available_amount: string, currency: string, eligible_order_count: int}
     */
    public function summary(Provider $provider): array
    {
        $provider->loadMissing('user');
        $orders = $this->completedOnlineOrders($provider)->get();
        $eligibleOrderCount = $orders->filter(fn (Order $order) => $this->isEligible($order))->count();
        $availableMinor = $this->availableMinor($provider, $orders);

        if (! $provider->isApproved() || ! $provider->user?->is_active) {
            $availableMinor = 0;
        }

        return [
            'available_amount' => Money::fromMinor($availableMinor),
            'currency' => config('marketplace.currency'),
            'eligible_order_count' => $eligibleOrderCount,
        ];
    }

    public function initiate(
        Provider $provider,
        User $admin,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
    ): ProviderPayout {
        if ($amountMinor <= 0) {
            throw new BookingException(__('Enter a payout amount greater than zero.'));
        }

        return DB::transaction(function () use ($provider, $admin, $amountMinor, $method, $idempotencyKey) {
            $orders = $this->completedOnlineOrders($provider, lockForUpdate: true)->get();
            $provider = Provider::query()->with('user')->lockForUpdate()->findOrFail($provider->id);

            $existing = ProviderPayout::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (
                    (int) $existing->provider_id === (int) $provider->id
                    && (int) $existing->created_by_admin_id === (int) $admin->id
                    && Money::toMinor((string) $existing->amount) === $amountMinor
                    && $existing->method === $method
                ) {
                    return $existing;
                }

                throw new BookingException(__('This payout request reference was already used for a different transaction.'));
            }

            if (! $provider->isApproved() || ! $provider->user?->is_active) {
                throw new BookingException(__('Payouts are unavailable while the provider account is not active and approved.'));
            }

            $availableMinor = $this->availableMinor($provider, $orders);
            if ($amountMinor > $availableMinor) {
                throw new BookingException(__('The payout cannot exceed the provider’s available online earnings.'));
            }

            AuditContext::set($admin, 'Provider payout initiated');

            return ProviderPayout::forceCreate([
                'provider_id' => $provider->id,
                'created_by_admin_id' => $admin->id,
                'amount' => Money::fromMinor($amountMinor),
                'currency' => config('marketplace.currency'),
                'method' => $method,
                'status' => ProviderPayoutStatus::Pending,
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }

    public function transition(
        Provider $provider,
        ProviderPayout $payout,
        User $admin,
        ProviderPayoutStatus $status,
        ?string $externalReference,
        ?string $reason,
    ): ProviderPayout {
        return DB::transaction(function () use ($provider, $payout, $admin, $status, $externalReference, $reason) {
            $orders = $this->completedOnlineOrders($provider, lockForUpdate: true)->get();
            $provider = Provider::query()->with('user')->lockForUpdate()->findOrFail($provider->id);
            $payout = ProviderPayout::query()->lockForUpdate()->findOrFail($payout->id);

            if ((int) $payout->provider_id !== (int) $provider->id) {
                abort(404);
            }

            if ($payout->status === $status) {
                $latestEvent = $payout->events()->reorder('id', 'desc')->first();
                if (
                    ($status === ProviderPayoutStatus::Paid && $payout->external_reference === $externalReference)
                    || ($status === ProviderPayoutStatus::Failed && $latestEvent?->note === $reason)
                ) {
                    return $payout;
                }
            }

            if ($payout->status !== ProviderPayoutStatus::Pending || ! in_array($status, [ProviderPayoutStatus::Paid, ProviderPayoutStatus::Failed], true)) {
                throw new BookingException(__('Only a pending payout can be marked paid or failed.'));
            }

            if ($status === ProviderPayoutStatus::Paid && ($externalReference === null || trim($externalReference) === '')) {
                throw new BookingException(__('Record the bank or mobile-money reference after confirming the transfer.'));
            }

            if ($status === ProviderPayoutStatus::Paid) {
                $externalReference = trim((string) $externalReference);
                if (ProviderPayout::query()
                    ->where('method', $payout->method)
                    ->where('external_reference', $externalReference)
                    ->where('id', '<>', $payout->id)
                    ->exists()) {
                    throw new BookingException(__('This transfer reference is already recorded.'));
                }
            }

            if ($status === ProviderPayoutStatus::Failed && ($reason === null || trim($reason) === '')) {
                throw new BookingException(__('Add a reason before marking this payout failed.'));
            }

            if ($status === ProviderPayoutStatus::Paid) {
                if (! $provider->isApproved() || ! $provider->user?->is_active) {
                    throw new BookingException(__('Do not transfer payout funds while the provider account is inactive or unapproved.'));
                }

                if ($this->availableMinor($provider, $orders, $payout->id) < Money::toMinor((string) $payout->amount)) {
                    throw new BookingException(__('This payout is currently on hold because some earnings are no longer eligible.'));
                }
            }

            AuditContext::set($admin, $reason ?? 'Provider payout marked paid');
            $payout->forceFill([
                'status' => $status,
                'external_reference' => $status === ProviderPayoutStatus::Paid ? $externalReference : null,
                'paid_at' => $status === ProviderPayoutStatus::Paid ? now() : null,
                'failed_at' => $status === ProviderPayoutStatus::Failed ? now() : null,
            ])->save();

            return $payout->refresh();
        });
    }

    public function recordReturn(
        Provider $provider,
        ProviderPayout $payout,
        User $admin,
        int $amountMinor,
        string $externalReference,
        string $reason,
        string $idempotencyKey,
    ): ProviderPayoutReturn {
        if ($amountMinor <= 0 || trim($externalReference) === '' || trim($reason) === '') {
            throw new BookingException(__('Enter a valid returned amount, reference and reason.'));
        }

        return DB::transaction(function () use ($provider, $payout, $admin, $amountMinor, $externalReference, $reason, $idempotencyKey) {
            Provider::query()->lockForUpdate()->findOrFail($provider->id);
            $payout = ProviderPayout::query()->lockForUpdate()->findOrFail($payout->id);

            if ((int) $payout->provider_id !== (int) $provider->id) {
                abort(404);
            }

            $existing = ProviderPayoutReturn::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (
                    (int) $existing->provider_payout_id === (int) $payout->id
                    && (int) $existing->created_by_admin_id === (int) $admin->id
                    && Money::toMinor((string) $existing->amount) === $amountMinor
                    && $existing->external_reference === $externalReference
                    && $existing->reason === $reason
                ) {
                    return $existing;
                }

                throw new BookingException(__('This return reference was already used for a different transaction.'));
            }

            if ($payout->status !== ProviderPayoutStatus::Paid) {
                throw new BookingException(__('Only a paid payout can be recorded as returned.'));
            }

            if (ProviderPayoutReturn::query()->where('external_reference', $externalReference)->exists()) {
                throw new BookingException(__('This return reference is already recorded.'));
            }

            $returnedMinor = Money::toMinor((string) $payout->returns()->sum('amount'));
            if ($amountMinor > Money::toMinor((string) $payout->amount) - $returnedMinor) {
                throw new BookingException(__('The returned amount cannot exceed the remaining paid amount.'));
            }

            AuditContext::set($admin, $reason);
            $return = new ProviderPayoutReturn;
            $return->forceFill([
                'created_by_admin_id' => $admin->id,
                'amount' => Money::fromMinor($amountMinor),
                'external_reference' => $externalReference,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
            ]);
            $payout->returns()->save($return);

            return $return;
        });
    }

    /**
     * @return Builder<Order>
     */
    private function completedOnlineOrders(Provider $provider, bool $lockForUpdate = false): Builder
    {
        $query = Order::query()
            ->where('provider_id', $provider->id)
            ->where('status', OrderStatus::Completed->value)
            ->whereHas('payment', fn ($payment) => $payment->where('method', 'sslcommerz'))
            ->with(['payment.attempts', 'payment.refunds', 'payment.gatewayRefundAttempts', 'disputes'])
            ->orderBy('completed_at')
            ->orderBy('id');

        return $lockForUpdate ? $query->lockForUpdate() : $query;
    }

    /** @param Collection<int, Order> $orders */
    private function availableMinor(Provider $provider, Collection $orders, ?int $ignorePayoutId = null): int
    {
        $eligibleEarningsMinor = 0;

        foreach ($orders as $order) {
            $earnedMinor = $this->earnedMinor($order);
            if ($this->isEligible($order)) {
                $eligibleEarningsMinor += $earnedMinor;
            }
        }

        $committedMinor = 0;
        ProviderPayout::query()
            ->where('provider_id', $provider->id)
            ->when($ignorePayoutId !== null, fn ($query) => $query->where('id', '<>', $ignorePayoutId))
            ->whereIn('status', [ProviderPayoutStatus::Pending->value, ProviderPayoutStatus::Paid->value])
            ->with('returns')
            ->get()
            ->each(function (ProviderPayout $payout) use (&$committedMinor) {
                $amountMinor = Money::toMinor((string) $payout->amount);
                $returnedMinor = $payout->returns
                    ->sum(fn (ProviderPayoutReturn $return) => Money::toMinor((string) $return->amount));
                $committedMinor += $payout->status === ProviderPayoutStatus::Pending
                    ? $amountMinor
                    : $amountMinor - $returnedMinor;
            });

        return max(0, $eligibleEarningsMinor - $committedMinor);
    }

    private function earnedMinor(Order $order): int
    {
        $payment = $order->payment;
        if (! $payment) {
            return 0;
        }

        $capturedMinor = $payment->attempts
            ->where('status', 'paid')
            ->sum(fn ($attempt) => Money::toMinor((string) $attempt->amount));
        $refundedMinor = $payment->refunds
            ->sum(fn ($refund) => Money::toMinor((string) $refund->amount));
        $commissionReversedMinor = $payment->refunds
            ->sum(fn ($refund) => Money::toMinor((string) $refund->commission_reversed_amount));

        return max(
            0,
            $capturedMinor
                - Money::toMinor((string) $order->platform_commission)
                - $refundedMinor
                + $commissionReversedMinor,
        );
    }

    private function isEligible(Order $order): bool
    {
        if (
            $order->completed_at === null
            || $order->completed_at->isAfter(now()->subDays(7))
            || ! $order->payment
            || ! in_array($order->payment->status, ['paid', 'partially_refunded'], true)
            || $order->payment->gatewayRefundAttempts->contains('status', 'pending')
        ) {
            return false;
        }

        return ! $order->disputes->contains(
            fn ($dispute) => in_array($dispute->status, [DisputeStatus::Open, DisputeStatus::UnderReview], true),
        );
    }
}
