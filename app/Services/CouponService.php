<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Exceptions\CouponException;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Str;

class CouponService
{
    public static function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }

    /**
     * Validate a coupon and calculate its discount. Never trusts the browser.
     *
     * Pass $lock = true inside the booking transaction: the coupon row is locked
     * (SELECT ... FOR UPDATE) before usage limits are counted, so two concurrent
     * bookings cannot both take the last redemption.
     *
     * @return array{0: Coupon, 1: int} the coupon and the discount in minor units
     */
    public function apply(string $code, User $customer, int $eligibleMinor, bool $lock = false): array
    {
        $query = Coupon::query()->where('code', self::normalize($code));

        if ($lock) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();

        if (! $coupon || ! $coupon->is_active) {
            throw new CouponException('That coupon code is not valid.');
        }

        $now = now();

        if ($coupon->starts_at && $coupon->starts_at->gt($now)) {
            throw new CouponException('This coupon is not active yet.');
        }

        if ($coupon->expires_at && $coupon->expires_at->lte($now)) {
            throw new CouponException('This coupon has expired.');
        }

        $minimum = Money::toMinor($coupon->minimum_order_amount);

        if ($eligibleMinor < $minimum) {
            throw new CouponException(sprintf(
                'Spend at least %s %s on services to use this coupon.',
                config('marketplace.currency'),
                Money::fromMinor($minimum)
            ));
        }

        if ($coupon->global_usage_limit !== null) {
            $used = CouponUsage::query()->where('coupon_id', $coupon->id)->where('status', 'applied')->count();

            if ($used >= $coupon->global_usage_limit) {
                throw new CouponException('This coupon has been fully redeemed.');
            }
        }

        if ($coupon->per_customer_usage_limit !== null) {
            $usedByCustomer = CouponUsage::query()
                ->where('coupon_id', $coupon->id)
                ->where('customer_id', $customer->id)
                ->where('status', 'applied')
                ->count();

            if ($usedByCustomer >= $coupon->per_customer_usage_limit) {
                throw new CouponException('You have already used this coupon the maximum number of times.');
            }
        }

        $raw = $coupon->discount_type === DiscountType::Percentage
            ? Money::percentOf($eligibleMinor, (string) $coupon->discount_value)
            : Money::toMinor($coupon->discount_value);

        $cap = $coupon->maximum_discount_amount !== null
            ? Money::toMinor($coupon->maximum_discount_amount)
            : $raw;

        $discount = min($raw, $cap, $eligibleMinor);

        if ($discount <= 0) {
            throw new CouponException('This coupon does not discount this order.');
        }

        return [$coupon, $discount];
    }
}
