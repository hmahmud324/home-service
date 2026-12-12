<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Order;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Who may take a job (spec 4.5 and 5.2): approved provider with the provider role,
 * offering EVERY service in the order, covering the order's area, free in that date + slot,
 * and not blocked on their own calendar for that date/slot (DECISIONS.md #20).
 */
class ProviderEligibility
{
    /**
     * @param  array<int, int>  $serviceIds
     * @return Builder<Provider>
     */
    public function eligibleProviders(array $serviceIds, int $areaId, string $date, int $slotId, ?int $excludeProviderId = null): Builder
    {
        $serviceIds = array_values(array_unique(array_map('intval', $serviceIds)));

        return Provider::query()
            ->where('service_providers.verification_status', VerificationStatus::Approved->value)
            ->whereHas('user', fn (Builder $q) => $q
                ->where('role', UserRole::Provider->value)
                ->where('is_active', true))
            ->whereIn('service_providers.id', function (QueryBuilder $q) use ($serviceIds) {
                $q->select('provider_id')
                    ->from('provider_services')
                    ->whereIn('service_id', $serviceIds)
                    ->where('is_active', true)
                    ->groupBy('provider_id')
                    ->havingRaw('count(distinct service_id) = ?', [count($serviceIds)]);
            })
            ->whereExists(function (QueryBuilder $q) use ($areaId) {
                $q->select(DB::raw(1))
                    ->from('provider_areas')
                    ->whereColumn('provider_areas.provider_id', 'service_providers.id')
                    ->where('provider_areas.service_area_id', $areaId)
                    ->where('provider_areas.is_active', true);
            })
            ->whereNotExists(function (QueryBuilder $q) use ($date, $slotId) {
                $q->select(DB::raw(1))
                    ->from('orders')
                    ->whereColumn('orders.provider_id', 'service_providers.id')
                    ->where('orders.scheduled_date', $date)
                    ->where('orders.time_slot_id', $slotId)
                    ->whereIn('orders.status', OrderStatus::slotHolding());
            })
            // A provider's own calendar block: whole day (time_slot_id NULL) or this one slot.
            // Soft-deleted blocks are ignored, so "remove" immediately restores availability.
            ->whereNotExists(function (QueryBuilder $q) use ($date, $slotId) {
                $q->select(DB::raw(1))
                    ->from('provider_unavailability')
                    ->whereColumn('provider_unavailability.provider_id', 'service_providers.id')
                    ->where('provider_unavailability.unavailable_on', $date)
                    ->whereNull('provider_unavailability.deleted_at')
                    ->where(function (QueryBuilder $w) use ($slotId) {
                        $w->whereNull('provider_unavailability.time_slot_id')
                            ->orWhere('provider_unavailability.time_slot_id', $slotId);
                    });
            })
            ->when($excludeProviderId, fn (Builder $q) => $q->where('service_providers.id', '!=', $excludeProviderId));
    }

    /** @param array<int, int> $serviceIds */
    public function isEligible(Provider $provider, array $serviceIds, int $areaId, string $date, int $slotId): bool
    {
        return $this->eligibleProviders($serviceIds, $areaId, $date, $slotId)
            ->whereKey($provider->id)
            ->exists();
    }

    /**
     * Booking-capacity rule for orders that are booked before a provider is assigned (spec 4.6):
     * there must be more free eligible providers than orders already waiting for the same area/date/slot.
     * This is an approximation (waiting orders may need different services); PlaceBooking serialises
     * bookings per area/date/slot with an advisory lock so the count cannot race.
     *
     * @param  array<int, int>  $serviceIds
     */
    public function slotHasCapacity(array $serviceIds, int $areaId, string $date, int $slotId): bool
    {
        $free = $this->eligibleProviders($serviceIds, $areaId, $date, $slotId)->count();

        $waiting = Order::query()
            ->where('service_area_id', $areaId)
            ->where('scheduled_date', $date)
            ->where('time_slot_id', $slotId)
            ->whereNull('provider_id')
            ->whereIn('status', OrderStatus::waitingForProvider())
            ->count();

        return $free > $waiting;
    }
}
