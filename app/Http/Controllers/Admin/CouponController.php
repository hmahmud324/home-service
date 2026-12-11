<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DiscountType;
use App\Models\Coupon;
use App\Services\CouponService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin coupon management and usage report (spec 4.9, phase 5).
 * Coupons are deactivated instead of deleted because coupon_usage and orders point at them.
 * Start/expiry are entered and shown in the marketplace timezone and stored as UTC.
 */
class CouponController
{
    public function index(): Response
    {
        $timezone = (string) config('marketplace.timezone');

        $coupons = Coupon::query()
            ->withCount([
                'usages as applied_count' => fn ($query) => $query->where('status', 'applied'),
                'usages as reversed_count' => fn ($query) => $query->where('status', 'reversed'),
            ])
            ->withSum(['usages as discount_total' => fn ($query) => $query->where('status', 'applied')], 'discount_amount')
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get()
            ->map(fn (Coupon $coupon) => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'description' => $coupon->description,
                'discount_type' => $coupon->discount_type->value,
                'discount_value' => $coupon->discount_value,
                'minimum_order_amount' => $coupon->minimum_order_amount,
                'maximum_discount_amount' => $coupon->maximum_discount_amount,
                'starts_at' => $coupon->starts_at?->timezone($timezone)->format('Y-m-d\TH:i'),
                'expires_at' => $coupon->expires_at?->timezone($timezone)->format('Y-m-d\TH:i'),
                'global_usage_limit' => $coupon->global_usage_limit,
                'per_customer_usage_limit' => $coupon->per_customer_usage_limit,
                'is_active' => $coupon->is_active,
                'applied_count' => (int) $coupon->applied_count,
                'reversed_count' => (int) $coupon->reversed_count,
                'discount_total' => $coupon->discount_total ?? '0.00',
            ]);

        return Inertia::render('marketplace/admin/Coupons', ['coupons' => $coupons]);
    }

    public function store(Request $request): RedirectResponse
    {
        Coupon::create($this->validated($request));

        return back()->with('success', 'Coupon created.');
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($this->validated($request, $coupon));

        return back()->with('success', 'Coupon updated. Existing orders keep the discount they were booked with.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        // Codes are stored normalized so "welcome10" and " Welcome10 " are the same coupon.
        $request->merge(['code' => CouponService::normalize((string) $request->input('code', ''))]);

        $money = ['nullable', 'numeric', 'min:0', 'max:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'];

        $rules = [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($coupon)],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', 'numeric', 'gt:0', 'max:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'minimum_order_amount' => $money,
            'maximum_discount_amount' => $money,
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'global_usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_customer_usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];

        if ($request->input('discount_type') === DiscountType::Percentage->value) {
            $rules['discount_value'][] = 'max:100';
        }

        if ($request->filled('starts_at')) {
            $rules['expires_at'][] = 'after:starts_at';
        }

        $data = $request->validate($rules);

        return [
            'code' => $data['code'],
            'description' => $data['description'] ?? null,
            'discount_type' => $data['discount_type'],
            'discount_value' => $data['discount_value'],
            'minimum_order_amount' => $data['minimum_order_amount'] ?? '0.00',
            'maximum_discount_amount' => $data['maximum_discount_amount'] ?? null,
            'starts_at' => $this->toUtc($data['starts_at'] ?? null),
            'expires_at' => $this->toUtc($data['expires_at'] ?? null),
            'global_usage_limit' => $data['global_usage_limit'] ?? null,
            'per_customer_usage_limit' => $data['per_customer_usage_limit'] ?? null,
            'is_active' => (bool) $data['is_active'],
        ];
    }

    private function toUtc(?string $value): ?CarbonImmutable
    {
        return $value === null || $value === ''
            ? null
            : CarbonImmutable::parse($value, (string) config('marketplace.timezone'))->utc();
    }
}
