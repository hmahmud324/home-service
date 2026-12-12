<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TimeSlot extends Model
{
    protected $fillable = ['label', 'starts_at', 'ends_at', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @param  Builder<TimeSlot>  $query
     * @return Builder<TimeSlot>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** "Morning 09:00-11:00" */
    public function displayLabel(): string
    {
        return sprintf('%s · %s–%s', $this->label, substr((string) $this->starts_at, 0, 5), substr((string) $this->ends_at, 0, 5));
    }
}
