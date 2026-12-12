<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One row per provider user (table: service_providers). */
class Provider extends Model
{
    protected $table = 'service_providers';

    // verification_status, nid_*, avg_rating and wallet_balance are privileged: set only by trusted code.
    protected $fillable = ['bio', 'experience_years'];

    // The encrypted NID must never be serialized into Inertia props or JSON.
    protected $hidden = ['nid_encrypted'];

    protected function casts(): array
    {
        return [
            'verification_status' => VerificationStatus::class,
            'nid_encrypted' => 'encrypted',
            'avg_rating' => 'decimal:2',
            'wallet_balance' => 'decimal:2',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'provider_services', 'provider_id', 'service_id')
            ->withPivot('is_active')->withTimestamps();
    }

    /** @return BelongsToMany<ServiceArea, $this> */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(ServiceArea::class, 'provider_areas', 'provider_id', 'service_area_id')
            ->withPivot('is_active')->withTimestamps();
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'provider_id');
    }

    /** @return HasMany<ProviderWalletTransaction, $this> */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(ProviderWalletTransaction::class);
    }

    /** @return HasMany<ProviderPayout, $this> */
    public function payouts(): HasMany
    {
        return $this->hasMany(ProviderPayout::class);
    }

    /** @return HasMany<ProviderUnavailability, $this> */
    public function unavailability(): HasMany
    {
        return $this->hasMany(ProviderUnavailability::class);
    }

    public function isApproved(): bool
    {
        return $this->verification_status === VerificationStatus::Approved;
    }
}
