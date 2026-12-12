<?php

namespace App\Services;

use App\Enums\NotificationEvent;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use App\Notifications\AdminOrderAlert;
use App\Notifications\CustomerOrderUpdate;
use App\Notifications\CustomerRefundRecorded;
use App\Notifications\ProviderJobUpdate;
use App\Notifications\ProviderVerificationResult;

/**
 * Maps marketplace events to notifications. Callers must invoke this AFTER their DB transaction
 * committed (PlaceBooking and OrderWorkflow do), never from inside the transaction: a rolled-back
 * booking must not email anybody.
 */
class MarketplaceNotifier
{
    public function bookingPlaced(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::OrderPlaced);
    }

    public function providerAssigned(Order $order): void
    {
        $order->provider?->user?->notify(new ProviderJobUpdate($order, NotificationEvent::ProviderAssigned));
    }

    public function providerReassigned(?Provider $previousProvider, Order $order, string $reason): void
    {
        $previousProvider?->user?->notify(new ProviderJobUpdate($order, NotificationEvent::OrderReassigned, $reason));
    }

    public function assignmentAccepted(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::AssignmentAccepted);
    }

    public function assignmentDeclined(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::AssignmentDeclined);

        // The order is back in the queue; every admin can pick it up, so tell all of them.
        User::query()->where('role', UserRole::Admin->value)->get()
            ->each(fn (User $admin) => $admin->notify(new AdminOrderAlert($order, NotificationEvent::OrderNeedsReassignment)));
    }

    public function workStarted(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::WorkStarted);
    }

    public function orderCompleted(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::OrderCompleted);
    }

    public function refundRecorded(Order $order, string $amount): void
    {
        $order->customer?->notify(new CustomerRefundRecorded($order, $amount));
    }

    /** Tell the party that did not cancel. An admin cancellation also frees the provider's slot. */
    public function orderCancelled(Order $order, User $actor, string $reason): void
    {
        if ($actor->role === UserRole::Customer) {
            $order->provider?->user?->notify(new ProviderJobUpdate($order, NotificationEvent::OrderCancelled, $reason));

            return;
        }

        $this->notifyCustomer($order, NotificationEvent::OrderCancelled, $reason);

        if ($actor->role === UserRole::Admin) {
            $order->provider?->user?->notify(new ProviderJobUpdate($order, NotificationEvent::OrderCancelled, $reason));
        }
    }

    public function paymentExpired(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::OrderCancelled, 'The 15-minute online payment window expired.');
    }

    public function verificationDecided(Provider $provider, VerificationStatus $status, ?string $notes): void
    {
        $provider->user?->notify(new ProviderVerificationResult($status, $notes));
    }

    private function notifyCustomer(Order $order, NotificationEvent $event, ?string $reason = null): void
    {
        $order->customer?->notify(new CustomerOrderUpdate($order, $event, $reason));
    }
}
