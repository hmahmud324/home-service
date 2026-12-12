<?php

namespace App\Support;

use App\Models\Coupon;

/** A server-calculated price breakdown. Integer minor units internally. */
final class Quote
{
    /**
     * @param  array<int, array{service_id:int, name:string, quantity:int, unit_price:int, visiting_fee:int, line_subtotal:int}>  $lines
     */
    public function __construct(
        public readonly array $lines,
        public readonly int $subtotal,
        public readonly int $serviceAmount,
        public readonly int $discount,
        public readonly int $total,
        public readonly ?Coupon $coupon,
        public readonly string $currency,
    ) {}

    /** @return array<int, int> */
    public function serviceIds(): array
    {
        return array_map(fn (array $l) => $l['service_id'], $this->lines);
    }

    /**
     * @return array{
     *     currency: string,
     *     lines: array<int, array{service_id: int, name: string, quantity: int, unit_price: string, visiting_fee: string, line_subtotal: string}>,
     *     subtotal: string,
     *     discount: string,
     *     total: string,
     *     coupon_code: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'lines' => array_map(fn (array $l) => [
                'service_id' => $l['service_id'],
                'name' => $l['name'],
                'quantity' => $l['quantity'],
                'unit_price' => Money::fromMinor($l['unit_price']),
                'visiting_fee' => Money::fromMinor($l['visiting_fee']),
                'line_subtotal' => Money::fromMinor($l['line_subtotal']),
            ], $this->lines),
            'subtotal' => Money::fromMinor($this->subtotal),
            'discount' => Money::fromMinor($this->discount),
            'total' => Money::fromMinor($this->total),
            'coupon_code' => $this->coupon?->code,
        ];
    }
}
