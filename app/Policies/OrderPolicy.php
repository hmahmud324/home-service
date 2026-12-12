<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

/**
 * WHO may act on an order. WHAT state it must be in is enforced by OrderWorkflow.
 * Policies need the HasMarketplaceRole trait on the User model.
 */
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            return (int) $order->customer_id === (int) $user->id;
        }

        return $this->isAssignedProvider($user, $order);
    }

    public function cancel(User $user, Order $order): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCustomer()
            && (int) $order->customer_id === (int) $user->id
            && in_array($order->status->value, config('marketplace.cancellation.customer_cancellable_statuses'), true);
    }

    public function review(User $user, Order $order): bool
    {
        return $user->isCustomer()
            && (int) $order->customer_id === (int) $user->id
            && $order->status === OrderStatus::Completed
            && $order->provider_id !== null;
    }

    /** Accept or decline an assignment. */
    public function respond(User $user, Order $order): bool
    {
        return $this->isAssignedProvider($user, $order);
    }

    public function start(User $user, Order $order): bool
    {
        return $this->isAssignedProvider($user, $order);
    }

    public function complete(User $user, Order $order): bool
    {
        return $user->isAdmin() || $this->isAssignedProvider($user, $order);
    }

    /** Assign or reassign a provider. */
    public function assign(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function refund(User $user, Order $order): bool
    {
        return $user->isAdmin() && $user->is_active;
    }

    private function isAssignedProvider(User $user, Order $order): bool
    {
        if (! $user->isProvider()) {
            return false;
        }

        $profile = $user->serviceProvider;

        return $profile !== null
            && $order->provider_id !== null
            && (int) $order->provider_id === (int) $profile->id;
    }
}
