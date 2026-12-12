<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderWalletTransaction;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderWorkflowTest extends MarketplaceTestCase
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
        config(['marketplace.provider_acceptance_required' => true]);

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

    private function statuses(Order $order): array
    {
        return OrderStatusLog::query()->where('order_id', $order->id)->orderBy('id')->pluck('new_status')->all();
    }

    public function test_admin_assigns_an_eligible_provider(): void
    {
        $order = $this->placeOrder();

        $order = $this->workflow->assignProvider($order, $this->provider, $this->admin);

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($this->provider->id, (int) $order->provider_id);
        $this->assertSame(1, OrderAssignment::query()->where('order_id', $order->id)->count());
        $this->assertSame(['pending', 'assigned'], $this->statuses($order));
        $this->assertSame($this->admin->id, (int) OrderStatusLog::query()->where('order_id', $order->id)->latest('id')->first()->changed_by_user_id);
    }

    public function test_acceptance_can_be_switched_off(): void
    {
        config(['marketplace.provider_acceptance_required' => false]);
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);

        $this->assertSame(OrderStatus::Accepted, $order->status);
        $this->assertSame(['pending', 'assigned', 'accepted'], $this->statuses($order));
    }

    public function test_unapproved_provider_cannot_be_assigned(): void
    {
        $pending = $this->makeProvider([$this->service->id], [$this->area->id], 'pending');

        $this->expectException(BookingException::class);
        $this->workflow->assignProvider($this->placeOrder(), $pending, $this->admin);
    }

    public function test_inactive_provider_cannot_be_assigned(): void
    {
        $this->provider->user->forceFill(['is_active' => false])->save();

        $this->expectException(BookingException::class);
        $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
    }

    public function test_provider_missing_a_service_cannot_be_assigned(): void
    {
        $other = $this->makeProvider([$this->makeService()->id], [$this->area->id]);

        $this->expectException(BookingException::class);
        $this->workflow->assignProvider($this->placeOrder(), $other, $this->admin);
    }

    public function test_provider_outside_the_area_cannot_be_assigned(): void
    {
        $other = $this->makeProvider([$this->service->id], [$this->makeArea('Uttara')->id]);

        $this->expectException(BookingException::class);
        $this->workflow->assignProvider($this->placeOrder(), $other, $this->admin);
    }

    public function test_full_lifecycle_writes_exactly_one_log_per_transition(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $providerUser = $this->provider->user;

        $order = $this->workflow->acceptAssignment($order, $providerUser);
        $order = $this->workflow->startWork($order, $providerUser);
        $order = $this->workflow->completeOrder($order, $providerUser, cashCollected: true);

        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertSame(['pending', 'assigned', 'accepted', 'in_progress', 'completed'], $this->statuses($order));
        $this->assertSame('completed', OrderAssignment::query()->where('order_id', $order->id)->sole()->end_reason);

        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('cash', $payment->method);
        $this->assertSame('paid', $payment->status);
        $this->assertSame('1100.00', $payment->amount);
        $this->assertSame($providerUser->id, (int) $payment->collected_by_user_id);

        $transaction = ProviderWalletTransaction::query()->where('order_id', $order->id)->sole();
        $this->assertSame('commission_due', $transaction->type);
        $this->assertSame('150.00', $transaction->amount);
        $this->assertSame('150.00', $this->provider->fresh()->wallet_balance);

        try {
            $this->workflow->completeOrder($order, $providerUser, cashCollected: true);
            $this->fail('A completed order must not create another payment or commission entry.');
        } catch (BookingException) {
            $this->assertSame(1, Payment::query()->where('order_id', $order->id)->count());
            $this->assertSame(1, ProviderWalletTransaction::query()->where('order_id', $order->id)->count());
        }
    }

    public function test_completion_requires_cash_confirmation_and_leaves_order_unchanged(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $providerUser = $this->provider->user;
        $order = $this->workflow->acceptAssignment($order, $providerUser);
        $order = $this->workflow->startWork($order, $providerUser);

        try {
            $this->workflow->completeOrder($order, $providerUser);
            $this->fail('Completing a paid order should require cash confirmation.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('Confirm that the customer paid', $e->getMessage());
        }

        $this->assertSame(OrderStatus::InProgress, $order->fresh()->status);
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, ProviderWalletTransaction::query()->count());
    }

    public function test_steps_cannot_be_skipped(): void
    {
        $order = $this->placeOrder();

        $this->expectException(BookingException::class);
        $this->workflow->completeOrder($order, $this->admin, cashCollected: true); // pending -> completed is not allowed
    }

    public function test_provider_decline_returns_the_order_for_reassignment(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $order = $this->workflow->rejectAssignment($order, $this->provider->user, 'Too far');

        $this->assertSame(OrderStatus::ReassignmentRequired, $order->status);
        $this->assertNull($order->provider_id);
        $this->assertSame('rejected', OrderAssignment::query()->where('order_id', $order->id)->sole()->end_reason);

        $second = $this->makeProvider([$this->service->id], [$this->area->id]);
        $order = $this->workflow->assignProvider($order, $second, $this->admin);
        $this->assertSame($second->id, (int) $order->provider_id);
    }

    public function test_reassignment_keeps_the_history(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $second = $this->makeProvider([$this->service->id], [$this->area->id]);

        $order = $this->workflow->reassignProvider($order, $second, $this->admin, 'Customer asked for a different technician');

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($second->id, (int) $order->provider_id);
        $this->assertSame(['pending', 'assigned', 'reassignment_required', 'assigned'], $this->statuses($order));

        $assignments = OrderAssignment::query()->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertCount(2, $assignments);
        $this->assertSame('reassigned', $assignments[0]->end_reason);
        $this->assertNull($assignments[1]->ended_at);
    }

    public function test_provider_cannot_act_on_a_job_assigned_to_someone_else(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $intruder = $this->makeProvider([$this->service->id], [$this->area->id]);

        $this->actingAs($intruder->user)->post("/provider/jobs/{$order->order_number}/accept")->assertForbidden();
        $this->assertSame(OrderStatus::Assigned, $order->fresh()->status);
    }

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->makeUser('customer'))->get("/customer/orders/{$order->order_number}")->assertForbidden();
        $this->actingAs($this->customer)->get("/customer/orders/{$order->order_number}")->assertOk();
    }

    public function test_only_admins_can_assign_over_http(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->customer)->post("/admin/orders/{$order->order_number}/assign", ['provider_id' => $this->provider->id])->assertForbidden();
        $this->actingAs($this->admin)->post("/admin/orders/{$order->order_number}/assign", ['provider_id' => $this->provider->id])->assertRedirect();

        $this->assertSame(OrderStatus::Assigned, $order->fresh()->status);
    }

    public function test_admin_order_page_offers_only_eligible_providers(): void
    {
        $order = $this->placeOrder();
        $this->makeProvider([$this->makeService()->id], [$this->area->id]); // wrong service: must not be listed

        $this->actingAs($this->admin)->get("/admin/orders/{$order->order_number}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('marketplace/admin/OrderShow')->has('candidates', 1));
    }

    public function test_database_blocks_a_double_booked_provider_slot(): void
    {
        $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);

        $second = Order::forceCreate([
            'order_number' => 'HS-TEST-'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'service_area_id' => $this->area->id,
            'address_snapshot' => $this->address->snapshot(),
            'time_slot_id' => $this->slot->id,
            'scheduled_date' => $this->dateFromToday(1),
            'status' => 'pending',
        ]);

        try {
            DB::transaction(fn () => DB::table('orders')->where('id', $second->id)->update(['provider_id' => $this->provider->id, 'status' => 'assigned']));
            $this->fail('The partial unique index should have blocked the double booking.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('orders_provider_slot_active_unique', $e->getMessage());
        }
    }

    public function test_order_items_are_frozen_once_the_order_leaves_pending(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);

        try {
            DB::transaction(fn () => OrderItem::query()->where('order_id', $order->id)->update(['quantity' => 5]));
            $this->fail('Order items should be immutable after assignment.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('can only change while the order is pending', $e->getMessage());
        }
    }

    public function test_status_log_is_append_only(): void
    {
        $order = $this->placeOrder();

        try {
            DB::transaction(fn () => DB::table('order_status_logs')->where('order_id', $order->id)->delete());
            $this->fail('The status log must be append-only.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }

    public function test_provider_wallet_ledger_is_append_only(): void
    {
        $order = $this->workflow->assignProvider($this->placeOrder(), $this->provider, $this->admin);
        $providerUser = $this->provider->user;
        $order = $this->workflow->acceptAssignment($order, $providerUser);
        $order = $this->workflow->startWork($order, $providerUser);
        $order = $this->workflow->completeOrder($order, $providerUser, cashCollected: true);

        try {
            DB::table('provider_wallet_transactions')
                ->where('order_id', $order->id)
                ->update(['amount' => '1.00']);
            $this->fail('Wallet ledger rows must be append-only.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }

    public function test_cancelling_before_work_restores_the_coupon(): void
    {
        Coupon::create([
            'code' => 'TEST10', 'discount_type' => 'percentage', 'discount_value' => '10.00',
            'minimum_order_amount' => '0.00', 'per_customer_usage_limit' => 1, 'is_active' => true,
        ]);
        $order = $this->placeOrder(['coupon_code' => 'TEST10']);

        $order = $this->workflow->cancelOrder($order, $this->customer, 'Plans changed');

        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('Plans changed', $order->cancellation_reason);
        $this->assertSame('reversed', CouponUsage::query()->where('order_id', $order->id)->sole()->status);
        $this->assertSame(['pending', 'cancelled'], $this->statuses($order));
    }

    public function test_cancelled_orders_cannot_be_cancelled_again(): void
    {
        $order = $this->workflow->cancelOrder($this->placeOrder(), $this->customer, 'Plans changed');

        $this->expectException(BookingException::class);
        $this->workflow->cancelOrder($order, $this->admin, 'Again');
    }
}
