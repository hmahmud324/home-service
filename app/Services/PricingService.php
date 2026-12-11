<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\Service;
use App\Models\User;
use App\Support\Money;
use App\Support\Quote;

/**
 * The only place prices are calculated. Formula (spec 4.7, proposed baseline):
 *   line_subtotal = quantity * unit_price + visiting_fee   (one visiting fee per service line)
 *   subtotal      = sum(line_subtotal)
 *   discount      = coupon discount on the eligible amount (services only unless configured otherwise)
 *   total         = max(0, subtotal - discount)
 * The database triggers recompute the same numbers; PlaceBooking verifies they match.
 */
class PricingService
{
    public function __construct(private CouponService $coupons) {}

    /**
     * @param  array<int, array{service_id: int|string, quantity: int|string}>  $items
     */
    public function quote(array $items, ?string $couponCode, User $customer, bool $lockCoupon = false): Quote
    {
        $merged = [];

        foreach ($items as $item) {
            $id = (int) $item['service_id'];
            $merged[$id] = ($merged[$id] ?? 0) + (int) $item['quantity'];
        }

        if ($merged === []) {
            throw new BookingException('Select at least one service.');
        }

        if (count($merged) > (int) config('marketplace.booking.max_items')) {
            throw new BookingException('You selected too many different services for one booking.');
        }

        $maxQuantity = (int) config('marketplace.booking.max_quantity');

        foreach ($merged as $quantity) {
            if ($quantity < 1 || $quantity > $maxQuantity) {
                throw new BookingException("Quantity must be between 1 and {$maxQuantity}.");
            }
        }

        $services = Service::query()->bookable()->whereIn('services.id', array_keys($merged))->get()->keyBy('id');

        if ($services->count() !== count($merged)) {
            throw new BookingException('One or more selected services are no longer available.');
        }

        $lines = [];
        $subtotal = 0;
        $serviceAmount = 0;

        foreach ($merged as $serviceId => $quantity) {
            $service = $services[$serviceId];
            $unit = Money::toMinor($service->base_price);
            $visit = Money::toMinor($service->visiting_fee);
            $line = $quantity * $unit + $visit;

            $lines[] = [
                'service_id' => $serviceId,
                'name' => $service->name,
                'quantity' => $quantity,
                'unit_price' => $unit,
                'visiting_fee' => $visit,
                'line_subtotal' => $line,
            ];

            $subtotal += $line;
            $serviceAmount += $quantity * $unit;
        }

        $coupon = null;
        $discount = 0;

        if ($couponCode !== null && trim($couponCode) !== '') {
            $eligible = config('marketplace.coupon_applies_to_visiting_fee') ? $subtotal : $serviceAmount;
            [$coupon, $discount] = $this->coupons->apply($couponCode, $customer, $eligible, $lockCoupon);
        }

        return new Quote(
            lines: $lines,
            subtotal: $subtotal,
            serviceAmount: $serviceAmount,
            discount: $discount,
            total: max(0, $subtotal - $discount),
            coupon: $coupon,
            currency: (string) config('marketplace.currency'),
        );
    }
}
