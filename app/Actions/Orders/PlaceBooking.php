<?php

namespace App\Actions\Orders;

use App\Exceptions\BookingException;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TimeSlot;
use App\Models\User;
use App\Services\MarketplaceNotifier;
use App\Services\PricingService;
use App\Services\ProviderEligibility;
use App\Support\AuditContext;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * place_booking (spec 5.1). Laravel owns the single transaction; nothing here commits on its own.
 * Rollback undoes the order, its items and the coupon usage together.
 *
 * @phpstan-type BookingData array{
 *     items: array<int, array{service_id: int|string, quantity: int|string}>,
 *     customer_address_id: int|string,
 *     scheduled_date: string,
 *     time_slot_id: int|string,
 *     coupon_code?: string|null,
 *     customer_notes?: string|null,
 *     payment_method?: 'cash'|'sslcommerz',
 *     payment_phone?: string|null,
 *     idempotency_key?: string|null
 * }
 */
class PlaceBooking
{
    public function __construct(
        private PricingService $pricing,
        private ProviderEligibility $eligibility,
        private MarketplaceNotifier $notifier,
    ) {}

    /**
     * @param  BookingData  $data
     */
    public function handle(User $customer, array $data): Order
    {
        $key = $data['idempotency_key'] ?? null;

        if ($key && ($existing = $this->findByKey($customer, $key))) {
            return $existing; // duplicate submission: return the original order
        }

        $address = CustomerAddress::query()->with('serviceArea')
            ->where('customer_id', $customer->id)
            ->find((int) $data['customer_address_id']);

        if (! $address) {
            throw new BookingException('Choose one of your saved addresses.');
        }

        if (! $address->serviceArea?->is_active) {
            throw new BookingException('We do not serve the area of that address right now.');
        }

        $slot = TimeSlot::query()->where('is_active', true)->find((int) $data['time_slot_id']);

        if (! $slot) {
            throw new BookingException('Choose an available time slot.');
        }

        $date = $this->validatedDate($data['scheduled_date'], $slot);

        $created = false;

        try {
            $order = DB::transaction(function () use ($customer, $data, $address, $slot, $date, &$created) {
                return $this->book($customer, $data, $address, $slot, $date, $created);
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = $this->findByKey($customer, $key))) {
                return $existing; // two identical requests raced; the unique index let only one win
            }

            throw $e;
        }

        if ($created) {
            // Only after the database committed: a failed booking must never notify the customer.
            $this->notifier->bookingPlaced($order);
        }

        return $order;
    }

    /**
     * @param  BookingData  $data
     */
    private function book(User $customer, array $data, CustomerAddress $address, TimeSlot $slot, string $date, bool &$created): Order
    {
        AuditContext::set($customer, 'Booking placed');

        // Serialise bookings for the same area/date/slot so the capacity check below cannot race.
        DB::select('select pg_advisory_xact_lock(?::int, ?::int)', [
            (int) $address->service_area_id,
            crc32($date.'|'.$slot->id) & 0x7FFFFFFF,
        ]);

        $key = $data['idempotency_key'] ?? null;

        if ($key && ($existing = $this->findByKey($customer, $key))) {
            return $existing; // a concurrent duplicate committed while we waited on the lock
        }

        $quote = $this->pricing->quote($data['items'], $data['coupon_code'] ?? null, $customer, lockCoupon: true);

        if (! $this->eligibility->slotHasCapacity($quote->serviceIds(), (int) $address->service_area_id, $date, (int) $slot->id)) {
            throw new BookingException('No provider is free for that area and time. Try another slot or date.');
        }

        $order = Order::forceCreate([
            'order_number' => $this->newOrderNumber(),
            'idempotency_key' => $data['idempotency_key'] ?? null,
            'customer_id' => $customer->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $address->service_area_id,
            'address_snapshot' => $this->addressSnapshot($address, $data),
            'time_slot_id' => $slot->id,
            'scheduled_date' => $date,
            'status' => 'pending',
            'payment_method' => $data['payment_method'] ?? 'cash',
            'coupon_id' => $quote->coupon?->id,
            'currency' => $quote->currency,
            'discount_amount' => Money::fromMinor($quote->discount),
            'commission_rate_snapshot' => config('marketplace.commission_rate'),
            'customer_notes' => $data['customer_notes'] ?? null,
        ]);

        foreach ($quote->lines as $line) {
            OrderItem::forceCreate([
                'order_id' => $order->id,
                'service_id' => $line['service_id'],
                'service_name' => $line['name'],
                'quantity' => $line['quantity'],
                'unit_price_snapshot' => Money::fromMinor($line['unit_price']),
                'visiting_fee_snapshot' => Money::fromMinor($line['visiting_fee']),
            ]);
        }

        // Triggers recalculated subtotal/total/commission. Reload and make sure PHP and PostgreSQL agree.
        $order->refresh();

        if (Money::toMinor($order->subtotal) !== $quote->subtotal || Money::toMinor($order->total_amount) !== $quote->total) {
            throw new RuntimeException('Order totals do not match the quote; the booking was rolled back.');
        }

        if ($quote->coupon) {
            CouponUsage::forceCreate([
                'coupon_id' => $quote->coupon->id,
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'discount_amount' => Money::fromMinor($quote->discount),
                'status' => 'applied',
                'used_at' => now(),
            ]);
        }

        if ($order->payment_method === 'sslcommerz') {
            Payment::forceCreate([
                'order_id' => $order->id,
                'method' => 'sslcommerz',
                'amount' => $order->total_amount,
                'currency' => $order->currency,
                'status' => 'pending',
            ]);
        }

        $created = true;

        return $order;
    }

    private function validatedDate(string $input, TimeSlot $slot): string
    {
        $tz = config('marketplace.timezone');
        $date = Carbon::createFromFormat('!Y-m-d', $input, $tz);
        $now = Carbon::now($tz);
        $today = $now->copy()->startOfDay();

        if ($date->lt($today)) {
            throw new BookingException('Choose today or a future date.');
        }

        if ($date->gt($today->copy()->addDays((int) config('marketplace.booking.max_days_ahead')))) {
            throw new BookingException('That date is too far ahead. Choose a nearer date.');
        }

        if ($date->isSameDay($today)) {
            $start = Carbon::createFromFormat('!Y-m-d H:i:s', $date->toDateString().' '.$slot->starts_at, $tz);

            if ($start->lte($now)) {
                throw new BookingException('That time slot has already started. Choose a later slot.');
            }
        }

        return $date->toDateString();
    }

    /**
     * @param  BookingData  $data
     * @return array<string, mixed>
     */
    private function addressSnapshot(CustomerAddress $address, array $data): array
    {
        $snapshot = $address->snapshot();

        if (($data['payment_method'] ?? 'cash') === 'sslcommerz') {
            $phone = trim((string) ($data['payment_phone'] ?? ''));

            if ($phone === '') {
                throw new BookingException('Enter a phone number for the online payment.');
            }

            $snapshot['contact_phone'] = $phone;
        }

        return $snapshot;
    }

    private function newOrderNumber(): string
    {
        do {
            $number = 'HS-'.Carbon::now(config('marketplace.timezone'))->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    private function findByKey(User $customer, string $key): ?Order
    {
        return Order::query()->where('customer_id', $customer->id)->where('idempotency_key', $key)->first();
    }
}
