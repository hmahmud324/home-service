<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Exceptions\BookingException;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\Provider;
use App\Models\User;
use App\Services\CashPaymentService;
use App\Services\MarketplaceNotifier;
use App\Services\ProviderEligibility;
use App\Support\AuditContext;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * assign_provider, reassign_provider, complete_order, handle_cancellation (spec section 6)
 * plus provider accept / reject / start. Every public method:
 *   1. opens ONE Laravel transaction (the only transaction owner),
 *   2. locks the order row,
 *   3. validates actor + state graph,
 *   4. changes status only through transition(), so the DB trigger logs it exactly once.
 *
 * Refunds and provider commission settlements are not implemented yet.
 * Notifications are sent after the transaction returns, never from inside it.
 */
class OrderWorkflow
{
    public function __construct(
        private ProviderEligibility $eligibility,
        private MarketplaceNotifier $notifier,
        private CashPaymentService $cashPayments,
    ) {}

    public function assignProvider(Order $order, Provider $provider, User $actor): Order
    {
        $order = DB::transaction(function () use ($order, $provider, $actor) {
            $order = $this->lock($order);
            $this->requireStatus($order, [OrderStatus::Pending, OrderStatus::ReassignmentRequired], 'assigned');
            $this->assign($order, $provider, $actor, null);

            return $order->refresh();
        });

        $this->notifier->providerAssigned($order);

        return $order;
    }

    public function reassignProvider(Order $order, Provider $newProvider, User $actor, string $reason): Order
    {
        // Loaded before the transaction so the old provider can be told after it commits.
        $previousProvider = $order->provider;

        $order = DB::transaction(function () use ($order, $newProvider, $actor, $reason) {
            $order = $this->lock($order);
            $this->requireStatus($order, [OrderStatus::Assigned, OrderStatus::Accepted], 'reassigned');

            if ((int) $order->provider_id === (int) $newProvider->id) {
                throw new BookingException('Choose a different provider.');
            }

            $this->release($order, $actor, $reason, 'reassigned');
            $this->assign($order, $newProvider, $actor, $reason);

            return $order->refresh();
        });

        $this->notifier->providerReassigned($previousProvider, $order, $reason);
        $this->notifier->providerAssigned($order);

        return $order;
    }

    public function acceptAssignment(Order $order, User $actor): Order
    {
        $order = DB::transaction(function () use ($order, $actor) {
            $order = $this->lock($order);
            $this->requireAssignedProvider($order, $actor);
            $this->transition($order, OrderStatus::Accepted, $actor, 'Provider accepted', ['accepted_at' => now()]);

            return $order->refresh();
        });

        $this->notifier->assignmentAccepted($order);

        return $order;
    }

    public function rejectAssignment(Order $order, User $actor, ?string $reason = null): Order
    {
        $order = DB::transaction(function () use ($order, $actor, $reason) {
            $order = $this->lock($order);
            $this->requireAssignedProvider($order, $actor);

            if ($order->status !== OrderStatus::Assigned) {
                throw new BookingException('You can only decline a job before accepting it. Contact support to hand back an accepted job.');
            }

            $this->release($order, $actor, $reason ?: 'Provider declined', 'rejected');

            return $order->refresh();
        });

        $this->notifier->assignmentDeclined($order);

        return $order;
    }

    public function startWork(Order $order, User $actor): Order
    {
        $order = DB::transaction(function () use ($order, $actor) {
            $order = $this->lock($order);
            $this->requireAssignedProvider($order, $actor);
            $this->transition($order, OrderStatus::InProgress, $actor, 'Work started', ['started_at' => now()]);

            return $order->refresh();
        });

        $this->notifier->workStarted($order);

        return $order;
    }

    public function completeOrder(Order $order, User $actor, bool $cashCollected = false): Order
    {
        $order = DB::transaction(function () use ($order, $actor, $cashCollected) {
            $order = $this->lock($order);

            if ($actor->role !== UserRole::Admin) {
                $this->requireAssignedProvider($order, $actor);
            }

            $this->requireStatus($order, [OrderStatus::InProgress], 'completed');

            if (Money::toMinor((string) $order->total_amount) > 0 && ! $cashCollected) {
                throw new BookingException('Confirm that the customer paid the cash amount before completing this order.');
            }

            $this->transition($order, OrderStatus::Completed, $actor, 'Work completed', ['completed_at' => now()]);
            $this->endAssignment($order, 'completed');
            $this->cashPayments->recordCompletedOrder($order, $actor);

            return $order->refresh();
        });

        $this->notifier->orderCompleted($order);

        return $order;
    }

    public function cancelOrder(Order $order, User $actor, string $reason): Order
    {
        $order = DB::transaction(function () use ($order, $actor, $reason) {
            $order = $this->lock($order);

            if ($order->status->isFinal()) {
                throw new BookingException('This order can no longer be cancelled.');
            }

            if ($actor->role === UserRole::Customer) {
                if ((int) $order->customer_id !== (int) $actor->id) {
                    throw new BookingException('This is not your order.');
                }

                if (! in_array($order->status->value, config('marketplace.cancellation.customer_cancellable_statuses'), true)) {
                    throw new BookingException('This order can no longer be cancelled online. Please contact support.');
                }
            } elseif ($actor->role !== UserRole::Admin) {
                throw new BookingException('You cannot cancel this order.');
            }

            $workNotStarted = $order->status !== OrderStatus::InProgress;

            $this->transition($order, OrderStatus::Cancelled, $actor, $reason, [
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => $reason,
            ]);

            $this->endAssignment($order, 'cancelled');

            // DECISION REQUIRED: coupon restoration policy. Baseline: restore when work had not started.
            if ($workNotStarted && config('marketplace.cancellation.restore_coupon_before_work_starts')) {
                CouponUsage::query()->where('order_id', $order->id)->where('status', 'applied')->update(['status' => 'reversed']);
            }

            return $order->refresh();
        });

        $this->notifier->orderCancelled($order, $actor, $reason);

        return $order;
    }

    // ------------------------------------------------------------------ internals

    private function lock(Order $order): Order
    {
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    /** @param array<int, OrderStatus> $allowed */
    private function requireStatus(Order $order, array $allowed, string $verb): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw new BookingException("An order that is {$order->status->label()} cannot be {$verb}.");
        }
    }

    private function requireAssignedProvider(Order $order, User $actor): void
    {
        $profile = $actor->serviceProvider;

        if (! $profile || $order->provider_id === null || (int) $order->provider_id !== (int) $profile->id) {
            throw new BookingException('This job is not assigned to you.');
        }
    }

    private function assign(Order $order, Provider $provider, User $actor, ?string $reason): void
    {
        // Lock the provider row so two admins cannot assign the same provider at the same moment.
        $provider = Provider::query()->lockForUpdate()->findOrFail($provider->id);
        $order->loadMissing('items');

        $eligible = $this->eligibility->isEligible(
            $provider,
            $order->items->pluck('service_id')->all(),
            (int) $order->service_area_id,
            $order->scheduled_date->toDateString(),
            (int) $order->time_slot_id,
        );

        if (! $eligible) {
            throw new BookingException('That provider is not eligible: they must be approved, offer every service in this order, cover its area and be free in that time slot.');
        }

        OrderAssignment::forceCreate([
            'order_id' => $order->id,
            'provider_id' => $provider->id,
            'assigned_by_user_id' => $actor->id,
            'assigned_at' => now(),
            'note' => $reason,
        ]);

        try {
            $this->transition($order, OrderStatus::Assigned, $actor, $reason ?? 'Provider assigned', [
                'provider_id' => $provider->id,
                'assigned_at' => now(),
            ]);

            // DECISION REQUIRED: when acceptance is not required, assignment confirms the job immediately.
            if (! config('marketplace.provider_acceptance_required')) {
                $this->transition($order, OrderStatus::Accepted, $actor, 'Auto-accepted (provider acceptance not required)', ['accepted_at' => now()]);
            }
        } catch (UniqueConstraintViolationException) {
            // orders_provider_slot_active_unique: the database is the final guard against double booking.
            throw new BookingException('That provider already has a job in this time slot.');
        }
    }

    /** Take the order away from its current provider (rejected or reassigned). Frees their slot. */
    private function release(Order $order, User $actor, string $reason, string $endReason): void
    {
        $this->transition($order, OrderStatus::ReassignmentRequired, $actor, $reason, [
            'provider_id' => null,
            'assigned_at' => null,
            'accepted_at' => null,
        ]);

        $this->endAssignment($order, $endReason);
    }

    private function endAssignment(Order $order, string $reason): void
    {
        OrderAssignment::query()
            ->where('order_id', $order->id)
            ->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => $reason]);
    }

    /**
     * The only place order status changes. The database trigger writes the audit row.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Order $order, OrderStatus $to, User $actor, ?string $reason, array $attributes = []): void
    {
        if (! $order->status->canTransitionTo($to)) {
            throw new BookingException("An order that is {$order->status->label()} cannot become {$to->label()}.");
        }

        AuditContext::set($actor, $reason);

        $order->forceFill(['status' => $to] + $attributes)->save();
    }
}
