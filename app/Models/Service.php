<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'base_price', 'visiting_fee',
        'estimated_duration_minutes', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'visiting_fee' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Active service inside an active category: the only services a customer may book. */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('services.is_active', true)
            ->whereHas('category', fn (Builder $c) => $c->where('is_active', true));
    }
}
