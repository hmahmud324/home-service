<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Concerns\ResolvesProvider;
use App\Models\ProviderUnavailability;
use App\Models\TimeSlot;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Provider availability calendar (DECISIONS.md #20). A provider blocks dates/slots so they are
 * not offered new jobs then. Existing orders are untouched: only ProviderEligibility reads this.
 */
class AvailabilityController
{
    use ResolvesProvider;

    public function index(Request $request): Response
    {
        $provider = $this->provider($request);
        [$today, $max] = $this->window();

        $blocks = ProviderUnavailability::query()
            ->where('provider_id', $provider->id)
            ->whereDate('unavailable_on', '>=', $today->toDateString())
            ->with('timeSlot:id,label,starts_at,ends_at')
            ->orderBy('unavailable_on')
            ->orderByRaw('time_slot_id NULLS FIRST')
            ->get()
            ->map(fn (ProviderUnavailability $block) => [
                'id' => $block->id,
                'date' => $block->unavailable_on->toDateString(),
                'time_slot' => $block->timeSlot?->displayLabel(),
                'whole_day' => $block->isWholeDay(),
                'reason' => $block->reason,
            ]);

        return Inertia::render('marketplace/provider/Availability', [
            'blocks' => $blocks,
            'timeSlots' => TimeSlot::query()->active()->orderBy('sort_order')->orderBy('starts_at')->get()
                ->map(fn (TimeSlot $slot) => ['id' => $slot->id, 'label' => $slot->displayLabel()]),
            'minDate' => $today->toDateString(),
            'maxDate' => $max->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $provider = $this->provider($request);
        [$today, $max] = $this->window();

        $slotId = $request->filled('time_slot_id') ? $request->integer('time_slot_id') : null;

        $data = $request->validate([
            'unavailable_on' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail) use ($today, $max): void {
                    $date = Carbon::parse((string) $value, (string) config('marketplace.timezone'))->startOfDay();

                    if ($date->lt($today) || $date->gt($max)) {
                        $fail('Choose a date between today and '.$max->toDateString().'.');
                    }
                },
                // Only live blocks count; a removed block may be created again.
                Rule::unique('provider_unavailability', 'unavailable_on')
                    ->where('provider_id', $provider->id)
                    ->whereNull('deleted_at')
                    ->where(fn ($query) => $slotId === null
                        ? $query->whereNull('time_slot_id')
                        : $query->where('time_slot_id', $slotId)),
            ],
            // Empty = the whole day. Only active slots can be blocked.
            'time_slot_id' => ['nullable', 'integer', Rule::exists('time_slots', 'id')->where('is_active', true)],
            'reason' => ['nullable', 'string', 'max:120'],
        ], [
            'unavailable_on.unique' => 'You already blocked that date and time.',
            'unavailable_on.required' => 'Choose the date you cannot work.',
            'unavailable_on.date_format' => 'Choose a valid date.',
            'time_slot_id.exists' => 'That time slot is not available.',
        ]);

        try {
            ProviderUnavailability::forceCreate([
                'provider_id' => $provider->id,
                'unavailable_on' => $data['unavailable_on'],
                'time_slot_id' => $data['time_slot_id'] ?? null,
                'reason' => $data['reason'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // provider_unavailability_live_unique: the database is the final guard against duplicates.
            return back()->withErrors(['unavailable_on' => 'You already blocked that date and time.']);
        }

        return back()->with('success', 'Marked unavailable. New jobs will not be offered for that period.');
    }

    public function destroy(ProviderUnavailability $block): RedirectResponse
    {
        Gate::authorize('delete', $block);

        // Soft delete keeps the audit trail; ProviderEligibility ignores removed blocks.
        $block->delete();

        return back()->with('success', 'Block removed. You can be offered jobs in that period again.');
    }

    /** @return array{0: Carbon, 1: Carbon} Today and the last bookable date, in marketplace time. */
    private function window(): array
    {
        $today = Carbon::now((string) config('marketplace.timezone'))->startOfDay();
        $max = $today->copy()->addDays((int) config('marketplace.booking.max_days_ahead'));

        return [$today, $max];
    }
}
