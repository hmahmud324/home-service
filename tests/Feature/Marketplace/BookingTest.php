<?php

namespace Tests\Feature\Marketplace;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Support\Str;

class BookingTest extends MarketplaceTestCase
{
    private User $customer;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    private CustomerAddress $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = $this->makeUser('customer');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $this->address = $this->makeAddress($this->customer, $this->area);
    }

    private function payload(array $overrides = []): array
    {
        return $this->bookingPayload($this->service, $this->address, $this->slot, $overrides);
    }

    private function percentCoupon(string $code = 'TEST10', array $attributes = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => $code, 'discount_type' => 'percentage', 'discount_value' => '10.00',
            'minimum_order_amount' => '0.00', 'per_customer_usage_limit' => 1, 'is_active' => true,
        ], $attributes));
    }

    public function test_customer_places_a_booking_and_triggers_calculate_totals(): void
    {
        $response = $this->actingAs($this->customer)->post('/book', $this->payload());

        $order = Order::query()->firstOrFail();
        $response->assertRedirect(route('customer.orders.show', $order->order_number));

        $this->assertSame('pending', $order->status->value);
        $this->assertSame('1100.00', $order->subtotal);           // 1000 + 100 visiting fee
        $this->assertSame('1100.00', $order->total_amount);
        $this->assertSame('150.00', $order->platform_commission);  // 15% of 1000.00 (visiting fee excluded)
        $this->assertSame(1, $order->items()->count());
        $this->assertSame('Gulshan', $order->address_snapshot['area']);

        $log = OrderStatusLog::query()->where('order_id', $order->id)->sole();
        $this->assertNull($log->old_status);
        $this->assertSame('pending', $log->new_status);
        $this->assertSame($this->customer->id, (int) $log->changed_by_user_id);
    }

    public function test_booked_prices_do_not_change_when_the_catalogue_changes(): void
    {
        $this->actingAs($this->customer)->post('/book', $this->payload());
        $this->service->update(['base_price' => '9999.00']);

        $order = Order::query()->firstOrFail()->fresh();
        $this->assertSame('1000.00', $order->items()->firstOrFail()->unit_price_snapshot);
        $this->assertSame('1100.00', $order->total_amount);
    }

    public function test_inactive_service_cannot_be_booked(): void
    {
        $this->service->update(['is_active' => false]);

        $this->actingAs($this->customer)->post('/book', $this->payload())->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_customer_cannot_book_with_someone_elses_address(): void
    {
        $other = $this->makeUser('customer');
        $otherAddress = $this->makeAddress($other, $this->area);

        $this->actingAs($this->customer)->post('/book', $this->payload(['customer_address_id' => $otherAddress->id]))
            ->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_past_dates_are_rejected(): void
    {
        $this->actingAs($this->customer)->post('/book', $this->payload(['scheduled_date' => $this->dateFromToday(-1)]))
            ->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_second_booking_for_a_full_slot_is_rejected(): void
    {
        $this->actingAs($this->customer)->post('/book', $this->payload())->assertSessionHasNoErrors();

        $other = $this->makeUser('customer');
        $otherAddress = $this->makeAddress($other, $this->area);
        $this->actingAs($other)->post('/book', $this->bookingPayload($this->service, $otherAddress, $this->slot))
            ->assertSessionHasErrors('order');

        $this->assertSame(1, Order::query()->count());
    }

    public function test_coupon_is_applied_server_side_and_usage_recorded(): void
    {
        $coupon = $this->percentCoupon();

        $this->actingAs($this->customer)->post('/book', $this->payload(['coupon_code' => 'test10']))->assertSessionHasNoErrors();

        $order = Order::query()->firstOrFail();
        $this->assertSame('100.00', $order->discount_amount);       // 10% of the 1000.00 service amount
        $this->assertSame('1000.00', $order->total_amount);          // 1100 - 100
        $this->assertSame('135.00', $order->platform_commission);    // 15% of (1000 - 100)
        $this->assertSame($coupon->id, $order->coupon_id);
        $this->assertSame('applied', CouponUsage::query()->where('order_id', $order->id)->sole()->status);
    }

    public function test_per_customer_coupon_limit_is_enforced(): void
    {
        $this->percentCoupon();

        $this->actingAs($this->customer)->post('/book', $this->payload(['coupon_code' => 'TEST10']))->assertSessionHasNoErrors();
        $this->actingAs($this->customer)
            ->post('/book', $this->payload(['coupon_code' => 'TEST10', 'scheduled_date' => $this->dateFromToday(2)]))
            ->assertSessionHasErrors('order');

        $this->assertSame(1, Order::query()->count());
    }

    public function test_global_coupon_limit_is_enforced_across_customers(): void
    {
        $this->percentCoupon('ONCE', ['global_usage_limit' => 1, 'per_customer_usage_limit' => null]);

        $this->actingAs($this->customer)->post('/book', $this->payload(['coupon_code' => 'ONCE']))->assertSessionHasNoErrors();

        $other = $this->makeUser('customer');
        $otherAddress = $this->makeAddress($other, $this->area);
        $this->actingAs($other)
            ->post('/book', $this->bookingPayload($this->service, $otherAddress, $this->slot, ['coupon_code' => 'ONCE', 'scheduled_date' => $this->dateFromToday(2)]))
            ->assertSessionHasErrors('order');

        $this->assertSame(1, CouponUsage::query()->count());
    }

    public function test_duplicate_submission_returns_the_same_order(): void
    {
        $key = (string) Str::uuid();

        $this->actingAs($this->customer)->post('/book', $this->payload(['idempotency_key' => $key]));
        $this->actingAs($this->customer)->post('/book', $this->payload(['idempotency_key' => $key]));

        $this->assertSame(1, Order::query()->count());
    }

    public function test_quote_endpoint_uses_server_prices(): void
    {
        $this->actingAs($this->customer)
            ->postJson('/book/quote', ['items' => [['service_id' => $this->service->id, 'quantity' => 2]]])
            ->assertOk()
            ->assertJsonPath('quote.subtotal', '2100.00')   // 2 x 1000 + one 100 visiting fee
            ->assertJsonPath('quote.total', '2100.00');
    }

    public function test_quote_reports_a_bad_coupon_without_failing(): void
    {
        $this->actingAs($this->customer)
            ->postJson('/book/quote', ['items' => [['service_id' => $this->service->id, 'quantity' => 1]], 'coupon_code' => 'NOPE'])
            ->assertOk()
            ->assertJsonPath('quote.discount', '0.00')
            ->assertJsonPath('coupon_error', 'That coupon code is not valid.');
    }
}
