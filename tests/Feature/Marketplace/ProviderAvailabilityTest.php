<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Enums\OrderStatus;
use App\Models\CustomerAddress;
use App\Models\Provider;
use App\Models\ProviderUnavailability;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use App\Services\ProviderEligibility;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Provider availability calendar (DECISIONS.md #20). A block stops NEW assignments only;
 * orders that already belong to the provider are never changed by it.
 */
class ProviderAvailabilityTest extends MarketplaceTestCase
{
    private User $customer;

    private User $admin;

    private ServiceArea $area;

    private TimeSlot $morning;

    private TimeSlot $afternoon;

    private Service $service;

    private Provider $provider;

    private CustomerAddress $address;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.provider_acceptance_required' => true]);

        $this->customer = $this->makeUser('customer');
        $this->admin = $this->makeUser('admin');
        $this->area = $this->makeArea();
        $this->morning = $this->makeSlot('09:00', '11:00');
        $this->afternoon = $this->makeSlot('14:00', '16:00');
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $this->address = $this->makeAddress($this->customer, $this->area);
        $this->date = $this->dateFromToday(2);
    }

    private function block(array $attributes = []): ProviderUnavailability
    {
        return ProviderUnavailability::forceCreate(array_merge([
            'provider_id' => $this->provider->id,
            'unavailable_on' => $this->date,
        ], $attributes));
    }

    private function isEligible(TimeSlot $slot): bool
    {
        return app(ProviderEligibility::class)->isEligible(
            $this->provider,
            [$this->service->id],
            $this->area->id,
            $this->date,
            $slot->id,
        );
    }

    public function test_guests_and_customers_cannot_manage_provider_availability(): void
    {
        $this->get('/provider/availability')->assertRedirect('/login');
        $this->post('/provider/availability', ['unavailable_on' => $this->date])->assertRedirect('/login');

        $this->actingAs($this->customer)->get('/provider/availability')->assertForbidden();
        $this->actingAs($this->customer)->post('/provider/availability', ['unavailable_on' => $this->date])->assertForbidden();
    }

    public function test_provider_blocks_a_whole_day_and_a_single_slot(): void
    {
        $this->actingAs($this->provider->user)
            ->post('/provider/availability', ['unavailable_on' => $this->date])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->provider->user)
            ->post('/provider/availability', [
                'unavailable_on' => $this->date,
                'time_slot_id' => $this->afternoon->id,
                'reason' => 'Dentist',
            ])
            ->assertSessionHasNoErrors();

        $rows = ProviderUnavailability::query()->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows[0]->isWholeDay());
        $this->assertSame($this->afternoon->id, (int) $rows[1]->time_slot_id);
        $this->assertSame('Dentist', $rows[1]->reason);
    }

    public function test_index_lists_only_this_providers_upcoming_blocks(): void
    {
        $this->block(['reason' => 'Family event']);

        $other = $this->makeProvider([$this->service->id], [$this->area->id]);
        ProviderUnavailability::forceCreate([
            'provider_id' => $other->id,
            'unavailable_on' => $this->date,
            'reason' => 'Not mine',
        ]);
        ProviderUnavailability::forceCreate([
            'provider_id' => $this->provider->id,
            'unavailable_on' => Carbon::now(config('marketplace.timezone'))->subDay()->toDateString(),
            'reason' => 'Past block',
        ]);

        $this->actingAs($this->provider->user)->get('/provider/availability')
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/provider/Availability')
                ->has('blocks', 1)
                ->where('blocks.0.date', $this->date)
                ->where('blocks.0.whole_day', true)
                ->where('blocks.0.reason', 'Family event')
                ->has('timeSlots', 2)
                ->where('minDate', Carbon::now(config('marketplace.timezone'))->toDateString()));
    }

    public function test_whole_day_block_removes_the_provider_from_every_slot(): void
    {
        $this->block();

        $this->assertFalse($this->isEligible($this->morning));
        $this->assertFalse($this->isEligible($this->afternoon));
    }

    public function test_slot_block_only_affects_that_slot(): void
    {
        $this->block(['time_slot_id' => $this->morning->id]);

        $this->assertFalse($this->isEligible($this->morning));
        $this->assertTrue($this->isEligible($this->afternoon));
    }

    public function test_blocked_provider_is_not_counted_for_booking_capacity(): void
    {
        $eligibility = app(ProviderEligibility::class);
        $serviceIds = [$this->service->id];

        $this->assertTrue($eligibility->slotHasCapacity($serviceIds, $this->area->id, $this->date, $this->morning->id));

        $block = $this->block();

        $this->assertFalse($eligibility->slotHasCapacity($serviceIds, $this->area->id, $this->date, $this->morning->id));

        $block->delete();

        $this->assertTrue($eligibility->slotHasCapacity($serviceIds, $this->area->id, $this->date, $this->morning->id));
    }

    public function test_removing_a_block_soft_deletes_it_and_restores_eligibility(): void
    {
        $block = $this->block(['time_slot_id' => $this->morning->id]);

        $this->actingAs($this->provider->user)
            ->delete("/provider/availability/{$block->id}")
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('provider_unavailability', ['id' => $block->id]);
        $this->assertTrue($this->isEligible($this->morning));
    }

    public function test_provider_cannot_remove_another_providers_block(): void
    {
        $block = $this->block();
        $other = $this->makeProvider([$this->service->id], [$this->area->id]);

        $this->actingAs($other->user)
            ->delete("/provider/availability/{$block->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('provider_unavailability', ['id' => $block->id, 'deleted_at' => null]);
    }

    public function test_blocking_after_assignment_does_not_change_an_existing_order(): void
    {
        $order = app(OrderWorkflow::class)->assignProvider(
            app(PlaceBooking::class)->handle(
                $this->customer,
                $this->bookingPayload($this->service, $this->address, $this->morning, ['scheduled_date' => $this->date]),
            ),
            $this->provider,
            $this->admin,
        );

        $this->block(['reason' => 'Plans changed']);

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::Assigned, $fresh->status);
        $this->assertSame($this->provider->id, (int) $fresh->provider_id);
    }

    public function test_validation_rejects_past_far_unknown_and_duplicate_blocks(): void
    {
        $timezone = config('marketplace.timezone');
        $yesterday = Carbon::now($timezone)->subDay()->toDateString();
        $tooFar = Carbon::now($timezone)->addDays((int) config('marketplace.booking.max_days_ahead') + 1)->toDateString();

        $this->actingAs($this->provider->user)
            ->post('/provider/availability', ['unavailable_on' => $yesterday])
            ->assertSessionHasErrors('unavailable_on');

        $this->actingAs($this->provider->user)
            ->post('/provider/availability', ['unavailable_on' => $tooFar])
            ->assertSessionHasErrors('unavailable_on');

        $this->actingAs($this->provider->user)
            ->post('/provider/availability', ['unavailable_on' => $this->date, 'time_slot_id' => 999999])
            ->assertSessionHasErrors('time_slot_id');

        $payload = ['unavailable_on' => $this->date, 'time_slot_id' => $this->morning->id];
        $this->actingAs($this->provider->user)->post('/provider/availability', $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->provider->user)->post('/provider/availability', $payload)->assertSessionHasErrors('unavailable_on');

        $this->assertSame(1, ProviderUnavailability::query()->count());
    }
}
