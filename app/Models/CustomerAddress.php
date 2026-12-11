<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerAddress extends Model
{
    use SoftDeletes;

    // customer_id and is_default are set explicitly by the controller, never from request input.
    protected $fillable = [
        'service_area_id', 'label', 'address_line', 'landmark', 'unit', 'instructions',
        'latitude', 'longitude', 'contact_name', 'contact_phone',
    ];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return BelongsTo<ServiceArea, $this> */
    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    /**
     * Immutable copy stored on the order so later edits never rewrite an old booking.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'label' => $this->label,
            'address_line' => $this->address_line,
            'landmark' => $this->landmark,
            'unit' => $this->unit,
            'instructions' => $this->instructions,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'contact_name' => $this->contact_name,
            'contact_phone' => $this->contact_phone,
            'area' => $this->serviceArea?->name,
        ];
    }
}
