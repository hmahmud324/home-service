<?php

namespace App\Models;

use App\Enums\ProviderPayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderPayout extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => ProviderPayoutStatus::class,
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_admin_id');
    }

    /** @return HasMany<ProviderPayoutEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ProviderPayoutEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<ProviderPayoutReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(ProviderPayoutReturn::class)->orderBy('created_at')->orderBy('id');
    }
}
