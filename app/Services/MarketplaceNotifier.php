<?php

namespace App\Services;

use App\Enums\NotificationEvent;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use App\Notifications\AdminDisputeAlert;
use App\Notifications\AdminOrderAlert;
use App\Notifications\CustomerOrderUpdate;
use App\Notifications\CustomerRefundRecorded;
use App\Notifications\ProviderJobUpdate;
use App\Notifications\ProviderVerificationResult;
use App\Support\SupportedLocale;
use Illuminate\Notifications\Notification;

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
        $this->notify($order->provider?->user, new ProviderJobUpdate($order, NotificationEvent::ProviderAssigned));
    }

    public function providerReassigned(?Provider $previousProvider, Order $order, string $reason): void
    {
        $this->notify($previousProvider?->user, new ProviderJobUpdate($order, NotificationEvent::OrderReassigned, $reason));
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
            ->each(fn (User $admin) => $this->notify($admin, new AdminOrderAlert($order, NotificationEvent::OrderNeedsReassignment)));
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
        $this->notify($order->customer, new CustomerRefundRecorded($order, $amount));
    }

    public function disputeOpened(Dispute $dispute): void
    {
        $dispute->loadMissing('order');

        User::query()->where('role', UserRole::Admin->value)->get()
            ->each(fn (User $admin) => $this->notify($admin, new AdminDisputeAlert($dispute)));
    }

    /** Tell the party that did not cancel. An admin cancellation also frees the provider's slot. */
    public function orderCancelled(Order $order, User $actor, string $reason): void
    {
        if ($actor->role === UserRole::Customer) {
            $this->notify($order->provider?->user, new ProviderJobUpdate($order, NotificationEvent::OrderCancelled, $reason));

            return;
        }

        $this->notifyCustomer($order, NotificationEvent::OrderCancelled, $reason);

        if ($actor->role === UserRole::Admin) {
            $this->notify($order->provider?->user, new ProviderJobUpdate($order, NotificationEvent::OrderCancelled, $reason));
        }
    }

    public function paymentExpired(Order $order): void
    {
        $this->notifyCustomer($order, NotificationEvent::OrderCancelled, 'The 15-minute online payment window expired.');
    }

    public function verificationDecided(Provider $provider, VerificationStatus $status, ?string $notes): void
    {
        $this->notify($provider->user, new ProviderVerificationResult($status, $notes));
    }

    private function notifyCustomer(Order $order, NotificationEvent $event, ?string $reason = null): void
    {
        $this->notify($order->customer, new CustomerOrderUpdate($order, $event, $reason));
    }

    private function notify(?User $recipient, Notification $notification): void
    {
        if ($recipient !== null) {
            $recipient->notify($notification->locale(SupportedLocale::resolve($recipient->preferred_locale)));
        }
    }
}
