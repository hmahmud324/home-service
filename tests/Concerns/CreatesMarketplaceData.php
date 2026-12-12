<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Small fixture helpers. They use forceFill()/create() directly so tests do not depend on factories. */
trait CreatesMarketplaceData
{
    protected function makeUser(string $role = 'customer', array $attributes = []): User
    {
        $user = new User;
        $user->forceFill(array_merge([
            'name' => ucfirst($role).' '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ], $attributes))->save();

        return $user;
    }

    protected function makeArea(string $name = 'Gulshan'): ServiceArea
    {
        return ServiceArea::create(['name' => $name, 'code' => Str::upper(Str::random(6)), 'city' => 'Dhaka', 'is_active' => true]);
    }

    protected function makeSlot(string $start = '09:00', string $end = '11:00'): TimeSlot
    {
        return TimeSlot::create(['label' => 'Slot '.Str::random(3), 'starts_at' => $start, 'ends_at' => $end, 'is_active' => true, 'sort_order' => 0]);
    }

    protected function makeService(string $price = '1000.00', string $fee = '100.00', array $attributes = []): Service
    {
        $category = Category::create(['name' => 'Cat '.Str::random(4), 'slug' => Str::lower(Str::random(10)), 'is_active' => true, 'sort_order' => 0]);

        return Service::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Service '.Str::random(4),
            'slug' => Str::lower(Str::random(10)),
            'base_price' => $price,
            'visiting_fee' => $fee,
            'estimated_duration_minutes' => 60,
            'is_active' => true,
        ], $attributes));
    }

    /** @param array<int, int> $serviceIds  @param array<int, int> $areaIds */
    protected function makeProvider(array $serviceIds, array $areaIds, string $status = 'approved'): Provider
    {
        $user = $this->makeUser('provider');

        $provider = new Provider;
        $provider->forceFill([
            'user_id' => $user->id,
            'verification_status' => $status,
            'nid_encrypted' => '1234567890',
            'nid_last4' => '7890',
            'submitted_at' => now(),
        ])->save();

        $provider->services()->sync(collect($serviceIds)->mapWithKeys(fn ($id) => [$id => ['is_active' => true]])->all());
        $provider->areas()->sync(collect($areaIds)->mapWithKeys(fn ($id) => [$id => ['is_active' => true]])->all());

        return $provider;
    }

    protected function makeAddress(User $customer, ServiceArea $area): CustomerAddress
    {
        $address = new CustomerAddress(['service_area_id' => $area->id, 'label' => 'Home', 'address_line' => 'House 1, Road 2']);
        $address->customer_id = $customer->id;
        $address->is_default = true;
        $address->save();

        return $address;
    }

    protected function dateFromToday(int $days = 1): string
    {
        return Carbon::now(config('marketplace.timezone'))->addDays($days)->toDateString();
    }

    /**
     * @return array{
     *     items: array<int, array{service_id: int|string, quantity: int|string}>,
     *     customer_address_id: int|string,
     *     scheduled_date: string,
     *     time_slot_id: int|string,
     *     coupon_code?: string|null,
     *     customer_notes?: string|null,
     *     idempotency_key?: string|null
     * }
     */
    protected function bookingPayload(Service $service, CustomerAddress $address, TimeSlot $slot, array $overrides = []): array
    {
        return array_merge([
            'items' => [['service_id' => $service->id, 'quantity' => 1]],
            'customer_address_id' => $address->id,
            'scheduled_date' => $this->dateFromToday(1),
            'time_slot_id' => $slot->id,
        ], $overrides);
    }
}
