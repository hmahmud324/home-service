<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountDeletionTest extends MarketplaceTestCase
{
    public function test_customer_with_no_history_is_hard_deleted(): void
    {
        $customer = $this->makeUser('customer');

        $this->actingAs($customer)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull(User::query()->find($customer->id));
    }

    public function test_customer_with_completed_order_is_deactivated_and_history_is_preserved(): void
    {
        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService();
        $provider = $this->makeProvider([$service->id], [$area->id]);
        $address = $this->makeAddress($customer, $area);

        $order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($service, $address, $slot),
        );

        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $provider, $admin);
        $order = $workflow->acceptAssignment($order, $provider->user);
        $order = $workflow->startWork($order, $provider->user);
        $workflow->completeOrder($order, $provider->user, cashCollected: true);

        $this->actingAs($customer)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertFalse($customer->fresh()->is_active);
        $this->assertSame(1, Order::query()->where('customer_id', $customer->id)->count());

        $this->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ]);
        $this->assertGuest();
    }

    public function test_user_with_notification_history_is_deactivated_and_notification_is_preserved(): void
    {
        $user = $this->makeUser('customer');
        $notificationId = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\CustomerRefundRecorded',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseHas('notifications', ['id' => $notificationId]);
    }

    public function test_customer_with_open_order_cannot_close_account(): void
    {
        $customer = $this->makeUser('customer');
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService();
        $this->makeProvider([$service->id], [$area->id]);
        $address = $this->makeAddress($customer, $area);

        app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($service, $address, $slot),
        );

        $this->actingAs($customer)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($customer);
        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_provider_with_outstanding_commission_cannot_close_account(): void
    {
        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $provider = $this->makeProvider([$service->id], [$area->id]);
        $address = $this->makeAddress($customer, $area);

        $order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($service, $address, $slot),
        );

        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $provider, $admin);
        $order = $workflow->acceptAssignment($order, $provider->user);
        $order = $workflow->startWork($order, $provider->user);
        $workflow->completeOrder($order, $provider->user, cashCollected: true);

        $this->actingAs($provider->user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertTrue($provider->user->fresh()->is_active);
    }

    public function test_provider_with_zero_balance_and_no_open_jobs_is_deactivated(): void
    {
        $service = $this->makeService();
        $area = $this->makeArea();
        $provider = $this->makeProvider([$service->id], [$area->id]);

        $this->actingAs($provider->user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertFalse($provider->user->fresh()->is_active);
    }

    public function test_last_active_admin_cannot_close_own_account(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($admin);
        $this->assertTrue($admin->fresh()->is_active);
    }
}
