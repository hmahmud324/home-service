<?php

namespace Tests\Feature\Marketplace;

use App\Models\TimeSlot;
use Inertia\Testing\AssertableInertia as Assert;

class AdminTimeSlotTest extends MarketplaceTestCase
{
    public function test_guests_and_non_admins_cannot_manage_time_slots(): void
    {
        $this->get('/admin/time-slots')->assertRedirect('/login');

        $customer = $this->makeUser('customer');

        $this->actingAs($customer)->get('/admin/time-slots')->assertForbidden();
        $this->actingAs($customer)->post('/admin/time-slots', [])->assertForbidden();
    }

    public function test_admin_creates_a_time_slot(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/time-slots', [
            'label' => 'Evening',
            'starts_at' => '16:00',
            'ends_at' => '18:00',
            'sort_order' => 3,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $slot = TimeSlot::query()->where('label', 'Evening')->sole();

        $this->assertSame('16:00:00', $slot->starts_at);
        $this->assertSame('18:00:00', $slot->ends_at);
        $this->assertSame(3, $slot->sort_order);
        $this->assertTrue($slot->is_active);
    }

    public function test_end_time_must_be_after_start_time(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/admin/time-slots', [
            'label' => 'Backwards',
            'starts_at' => '18:00',
            'ends_at' => '16:00',
            'sort_order' => 0,
            'is_active' => true,
        ])->assertSessionHasErrors('ends_at');

        $this->assertSame(0, TimeSlot::query()->count());
    }

    public function test_admin_deactivates_a_slot_instead_of_deleting_it(): void
    {
        $admin = $this->makeUser('admin');
        $slot = $this->makeSlot();

        $this->actingAs($admin)->put("/admin/time-slots/{$slot->id}", [
            'label' => $slot->label,
            'starts_at' => '09:00',
            'ends_at' => '11:00',
            'sort_order' => 0,
            'is_active' => false,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($slot->fresh()->is_active);
        $this->assertDatabaseHas('time_slots', ['id' => $slot->id, 'is_active' => false]);
    }

    public function test_admin_index_lists_slots_with_booking_counts(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeSlot();

        $this->actingAs($admin)->get('/admin/time-slots')->assertInertia(fn (Assert $page) => $page
            ->component('marketplace/admin/TimeSlots')
            ->has('timeSlots', 1)
            ->has('timeSlots.0.orders_count'));
    }
}
