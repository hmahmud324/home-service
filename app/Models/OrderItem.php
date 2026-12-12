<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Price/fee/name snapshots taken at booking time. line_subtotal is a generated column. */
class OrderItem extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'unit_price_snapshot' => 'decimal:2',
            'visiting_fee_snapshot' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
