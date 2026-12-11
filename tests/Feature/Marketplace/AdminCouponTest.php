<?php

namespace Tests\Feature\Marketplace;

use App\Models\Coupon;
use Inertia\Testing\AssertableInertia as Assert;

class AdminCouponTest extends MarketplaceTestCase
{
    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => 'WELCOME10',
            'description' => '10% off services',
            'discount_type' => 'percentage',
            'discount_value' => '10.00',
            'minimum_order_amount' => '1000.00',
            'maximum_discount_amount' => '500.00',
            'starts_at' => '',
            'expires_at' => '',
            'global_usage_limit' => '100',
            'per_customer_usage_limit' => '1',
            'is_active' => true,
        ], $overrides);
    }

    public function test_guests_and_non_admins_cannot_manage_coupons(): void
    {
        $this->get('/admin/coupons')->assertRedirect('/login');

        $customer = $this->makeUser('customer');

        $this->actingAs($customer)->get('/admin/coupons')->assertForbidden();
        $this->actingAs($customer)->post('/admin/coupons', $this->payload())->assertForbidden();
    }

    public function test_admin_creates_a_coupon_and_the_code_is_normalized(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/coupons', $this->payload([
            'code' => '  welcome10 ',
            'starts_at' => '2026-12-01T10:00',
            'expires_at' => '2026-12-31T23:59',
        ]))->assertSessionHasNoErrors();

        $coupon = Coupon::query()->sole();

        $this->assertSame('WELCOME10', $coupon->code);
        $this->assertSame('percentage', $coupon->discount_type->value);
        $this->assertSame('10.00', $coupon->discount_value);
        $this->assertSame('500.00', $coupon->maximum_discount_amount);
        $this->assertSame(100, $coupon->global_usage_limit);
        $this->assertSame(1, $coupon->per_customer_usage_limit);
        $this->assertTrue($coupon->is_active);

        // Entered in Asia/Dhaka (UTC+6) and stored as UTC.
        $this->assertSame('2026-12-01 04:00:00', $coupon->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 17:59:00', $coupon->expires_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_duplicate_codes_are_rejected_after_normalization(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/coupons', $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($admin)->post('/admin/coupons', $this->payload(['code' => 'welcome10']))
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Coupon::query()->count());
    }

    public function test_percentage_discount_cannot_exceed_100(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/coupons', $this->payload(['discount_value' => '150.00']))
            ->assertSessionHasErrors('discount_value');

        $this->assertSame(0, Coupon::query()->count());
    }

    public function test_expiry_must_be_after_the_start_date(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/coupons', $this->payload([
            'starts_at' => '2026-12-10T10:00',
            'expires_at' => '2026-12-09T10:00',
        ]))->assertSessionHasErrors('expires_at');

        $this->assertSame(0, Coupon::query()->count());
    }

    public function test_admin_deactivates_a_coupon_instead_of_deleting_it(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/coupons', $this->payload())->assertSessionHasNoErrors();

        $coupon = Coupon::query()->sole();

        $this->actingAs($admin)->put("/admin/coupons/{$coupon->id}", $this->payload([
            'code' => $coupon->code,
            'is_active' => false,
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($coupon->fresh()->is_active);
        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'is_active' => false]);
    }

    public function test_admin_index_shows_usage_totals(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/coupons', $this->payload([
            'starts_at' => '2026-12-01T10:00',
        ]))->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/admin/coupons')->assertInertia(fn (Assert $page) => $page
            ->component('marketplace/admin/Coupons')
            ->has('coupons', 1)
            ->where('coupons.0.code', 'WELCOME10')
            ->where('coupons.0.starts_at', '2026-12-01T10:00')
            ->where('coupons.0.applied_count', 0)
            ->where('coupons.0.reversed_count', 0)
            ->where('coupons.0.discount_total', '0.00'));
    }
}
