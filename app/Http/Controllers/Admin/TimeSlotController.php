<?php

namespace App\Http\Controllers\Admin;

use App\Models\TimeSlot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin master data: bookable time slots (spec 4.6, phase 2).
 * Slots are deactivated instead of deleted because orders point at them (spec 8.1).
 * Deactivating a slot only hides it from new bookings; existing orders keep their slot.
 */
class TimeSlotController
{
    public function index(): Response
    {
        return Inertia::render('marketplace/admin/TimeSlots', [
            'timeSlots' => TimeSlot::query()
                ->withCount('orders')
                ->orderBy('sort_order')
                ->orderBy('starts_at')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        TimeSlot::create($this->validated($request));

        return back()->with('success', 'Time slot created.');
    }

    public function update(Request $request, TimeSlot $timeSlot): RedirectResponse
    {
        $timeSlot->update($this->validated($request));

        return back()->with('success', 'Time slot updated. Existing orders keep their booked slot.');
    }

    /** @return array{label: string, starts_at: string, ends_at: string, sort_order: int, is_active: bool} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'sort_order' => ['nullable', 'integer', 'between:-1000,1000'],
            'is_active' => ['required', 'boolean'],
        ]);

        return [
            'label' => $data['label'],
            'starts_at' => $data['starts_at'].':00',
            'ends_at' => $data['ends_at'].':00',
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => (bool) $data['is_active'],
        ];
    }
}
