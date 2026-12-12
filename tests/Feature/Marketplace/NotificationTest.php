<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Enums\NotificationEvent;
use App\Exceptions\BookingException;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use App\Notifications\CustomerOrderUpdate;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Notifications (spec 4.14): database + mail, queued, and only ever sent after the transaction
 * committed. The test suite runs queue=sync so the queued notification is processed immediately.
 */
class NotificationTest extends MarketplaceTestCase
{
    private User $customer;

    private User $admin;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    private CustomerAddress $address;

    private OrderWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'marketplace.provider_acceptance_required' => true,
            'queue.default' => 'sync',
        ]);

        $this->customer = $this->makeUser('customer');
        $this->admin = $this->makeUser('admin');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $this->address = $this->makeAddress($this->customer, $this->area);
        $this->workflow = app(OrderWorkflow::class);
    }

    private function placeOrder(array $overrides = []): Order
    {
        return app(PlaceBooking::class)->handle($this->customer, $this->bookingPayload($this->service, $this->address, $this->slot, $overrides));
    }

    private function notified(User $user, NotificationEvent $event): ?DatabaseNotification
    {
        return $user->notifications()->get()
            ->first(fn (DatabaseNotification $row) => ($row->data['event'] ?? null) === $event->value);
    }

    private function assertNotified(User $user, NotificationEvent $event): DatabaseNotification
    {
        $row = $this->notified($user, $event);
        $this->assertNotNull($row, "Expected a {$event->value} notification for {$user->email}.");

        return $row;
    }

    public function test_guest_cannot_open_the_inbox(): void
    {
        $this->get('/notifications')->assertRedirect('/login');
        $this->post('/notifications/read-all')->assertRedirect('/login');
    }

    public function test_booking_placed_notifies_the_customer_in_the_database(): void
    {
        $order = $this->placeOrder();

        $row = $this->assertNotified($this->customer, NotificationEvent::OrderPlaced);

        $this->assertNull($row->read_at);
        $this->assertSame($order->order_number, $row->data['order_number']);
        $this->assertSame('/customer/orders/'.$order->order_number, $row->data['url']);
        $this->assertStringContainsString($order->order_number, $row->data['title']);
    }

    public function test_customer_notification_content_uses_the_recipient_language(): void
    {
        $this->customer->forceFill(['preferred_locale' => 'bn'])->save();

        $this->placeOrder();

        $row = $this->assertNotified($this->customer, NotificationEvent::OrderPlaced);

        $this->assertStringContainsString('বুকিং গ্রহণ করা হয়েছে', $row->data['title']);
        $this->assertStringContainsString('আপনার বুকিং পেয়েছি', $row->data['message']);
    }

    public function test_customer_updates_use_database_and_mail_channels(): void
    {
        $notification = new CustomerOrderUpdate($this->placeOrder(), NotificationEvent::OrderPlaced);

        $this->assertSame(['database', 'mail'], $notification->via($this->customer));
    }

    public function test_lifecycle_events_notify_the_right_person(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $this->assertNotified($this->provider->user, NotificationEvent::ProviderAssigned);

        $order = $this->workflow->acceptAssignment($order, $this->provider->user);
        $this->assertNotified($this->customer, NotificationEvent::AssignmentAccepted);

        $order = $this->workflow->startWork($order, $this->provider->user);
        $this->assertNotified($this->customer, NotificationEvent::WorkStarted);

        $this->workflow->completeOrder($order, $this->provider->user, cashCollected: true);
        $this->assertNotified($this->customer, NotificationEvent::OrderCompleted);
    }

    public function test_provider_decline_notifies_the_customer_and_every_admin(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);

        $this->workflow->rejectAssignment($order, $this->provider->user, 'Too far');

        $this->assertNotified($this->customer, NotificationEvent::AssignmentDeclined);
        $this->assertNotified($this->admin, NotificationEvent::OrderNeedsReassignment);
    }

    public function test_reassignment_notifies_the_old_and_the_new_provider(): void
    {
        $old = $this->provider;
        $new = $this->makeProvider([$this->service->id], [$this->area->id]);
        $order = $this->workflow->assignProvider($this->placeOrder(), $old, $this->admin);

        $this->workflow->reassignProvider($order, $new, $this->admin, 'Customer asked for someone else');

        $this->assertNotified($old->user, NotificationEvent::OrderReassigned);
        $this->assertNotified($new->user, NotificationEvent::ProviderAssigned);
    }

    public function test_customer_cancellation_notifies_the_provider_only(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);

        $this->workflow->cancelOrder($order, $this->customer, 'Changed my mind');

        $this->assertNotified($this->provider->user, NotificationEvent::OrderCancelled);
        $this->assertNull($this->notified($this->customer, NotificationEvent::OrderCancelled));
    }

    public function test_admin_cancellation_notifies_customer_and_provider(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);

        $this->workflow->cancelOrder($order, $this->admin, 'Provider emergency');

        $this->assertNotified($this->customer, NotificationEvent::OrderCancelled);
        $this->assertNotified($this->provider->user, NotificationEvent::OrderCancelled);
    }

    public function test_verification_decision_notifies_the_provider(): void
    {
        $pending = $this->makeProvider([$this->service->id], [$this->area->id], 'pending');

        $this->actingAs($this->admin)
            ->post("/admin/providers/{$pending->id}/status", ['status' => 'approved', 'notes' => 'Documents verified'])
            ->assertSessionHasNoErrors();

        $row = $this->assertNotified($pending->user, NotificationEvent::VerificationDecided);
        $this->assertSame('approved', $row->data['status']);
    }

    public function test_a_failed_booking_sends_no_notification(): void
    {
        // Nobody offers this service, so the capacity check rejects the booking.
        $unserved = $this->makeService();

        try {
            app(PlaceBooking::class)->handle($this->customer, $this->bookingPayload($unserved, $this->address, $this->slot));
            $this->fail('The booking should have been rejected.');
        } catch (BookingException) {
            // expected: rolled back before any notification
        }

        $this->assertSame(0, $this->customer->notifications()->count());
    }

    public function test_a_failed_assignment_does_not_notify_the_provider(): void
    {
        $pending = $this->makeProvider([$this->service->id], [$this->area->id], 'pending');
        $order = $this->placeOrder();

        try {
            $this->workflow->assignProvider($order, $pending, $this->admin);
            $this->fail('An unapproved provider must not be assigned.');
        } catch (BookingException) {
            // expected
        }

        $this->assertSame(0, $pending->user->notifications()->count());
    }

    public function test_inbox_lists_only_your_own_notifications(): void
    {
        $order = $this->placeOrder();
        $other = $this->makeUser('customer');
        $other->notify(new CustomerOrderUpdate($order, NotificationEvent::OrderPlaced));

        $this->actingAs($this->customer)->get('/notifications')
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/Notifications')
                ->has('notifications.data', 1)
                ->where('notifications.data.0.url', '/customer/orders/'.$order->order_number)
                ->where('notifications.data.0.read', false)
                ->where('unread', 1)
                ->where('inbox.unread', 1));
    }

    public function test_marking_a_notification_read_requires_owning_it(): void
    {
        $order = $this->placeOrder();
        $row = $this->assertNotified($this->customer, NotificationEvent::OrderPlaced);
        $other = $this->makeUser('customer');

        $this->actingAs($other)
            ->post("/notifications/{$row->id}/read")
            ->assertForbidden();

        $this->assertNull($row->fresh()->read_at);

        $this->actingAs($this->customer)
            ->post("/notifications/{$row->id}/read")
            ->assertRedirect();

        $this->assertNotNull($row->fresh()->read_at);

        // A non-UUID key must 404 instead of reaching PostgreSQL's uuid cast.
        $this->actingAs($this->customer)
            ->post('/notifications/not-a-uuid/read')
            ->assertNotFound();
    }

    public function test_mark_all_read_only_touches_the_current_user(): void
    {
        $order = $this->placeOrder();
        $this->customer->notify(new CustomerOrderUpdate($order, NotificationEvent::WorkStarted));
        $other = $this->makeUser('customer');
        $other->notify(new CustomerOrderUpdate($order, NotificationEvent::OrderPlaced));

        $this->actingAs($this->customer)
            ->post('/notifications/read-all')
            ->assertRedirect();

        $this->assertSame(0, $this->customer->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }
}
