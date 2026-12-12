<?php

namespace App\Http\Controllers\Customer;

use App\Models\CustomerAddress;
use App\Models\ServiceArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AddressController
{
    public function index(Request $request): Response
    {
        $addresses = $request->user()->customerAddresses()->with('serviceArea:id,name,is_active')
            ->orderByDesc('is_default')->orderBy('label')->get()
            ->map(fn (CustomerAddress $a) => [
                'id' => $a->id,
                'label' => $a->label,
                'service_area_id' => $a->service_area_id,
                'area' => $a->serviceArea?->name,
                'serviceable' => (bool) $a->serviceArea?->is_active,
                'address_line' => $a->address_line,
                'landmark' => $a->landmark,
                'unit' => $a->unit,
                'instructions' => $a->instructions,
                'contact_name' => $a->contact_name,
                'contact_phone' => $a->contact_phone,
                'is_default' => $a->is_default,
            ]);

        return Inertia::render('marketplace/customer/Addresses', [
            'addresses' => $addresses,
            'areas' => ServiceArea::query()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $user = $request->user();

        DB::transaction(function () use ($data, $user) {
            $address = new CustomerAddress(Arr::except($data, ['is_default']));
            $address->customer_id = $user->id;
            $address->is_default = false;
            $address->save();

            $isFirst = ! CustomerAddress::query()->where('customer_id', $user->id)->where('is_default', true)->exists();

            if ($isFirst || ! empty($data['is_default'])) {
                $this->makeDefault($address);
            }
        });

        return back()->with('success', 'Address saved.');
    }

    public function update(Request $request, CustomerAddress $address): RedirectResponse
    {
        Gate::authorize('update', $address);

        $data = $request->validate($this->rules());

        DB::transaction(function () use ($data, $address) {
            $address->update(Arr::except($data, ['is_default']));

            if (! empty($data['is_default'])) {
                $this->makeDefault($address);
            }
        });

        return back()->with('success', 'Address updated.');
    }

    public function destroy(CustomerAddress $address): RedirectResponse
    {
        Gate::authorize('delete', $address);

        // Soft delete: old orders keep their own address snapshot.
        $address->delete();

        return back()->with('success', 'Address removed.');
    }

    public function setDefault(CustomerAddress $address): RedirectResponse
    {
        Gate::authorize('update', $address);

        DB::transaction(fn () => $this->makeDefault($address));

        return back()->with('success', 'Default address changed.');
    }

    private function makeDefault(CustomerAddress $address): void
    {
        CustomerAddress::query()->where('customer_id', $address->customer_id)->where('id', '!=', $address->id)->update(['is_default' => false]);
        CustomerAddress::query()->whereKey($address->id)->update(['is_default' => true]);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:30'],
            'service_area_id' => ['required', Rule::exists('service_areas', 'id')->where('is_active', true)],
            'address_line' => ['required', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:120'],
            'unit' => ['nullable', 'string', 'max:60'],
            'instructions' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-]{7,20}$/'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
