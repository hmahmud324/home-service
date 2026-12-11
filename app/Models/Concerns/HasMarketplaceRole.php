<?php

namespace App\Models\Concerns;

use App\Enums\UserRole;
use App\Models\CustomerAddress;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Add to the starter kit's App\Models\User:   use HasMarketplaceRole;
 *
 * `role` is deliberately NOT mass assignable. It is set only by trusted code
 * (admin command, provider application, seeders) with forceFill().
 */
trait HasMarketplaceRole
{
    /** Laravel calls initialize<TraitName>() automatically; this adds the enum cast without editing User::casts(). */
    public function initializeHasMarketplaceRole(): void
    {
        $this->mergeCasts(['role' => UserRole::class]);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isProvider(): bool
    {
        return $this->role === UserRole::Provider;
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    /** @return HasOne<Provider, $this> */
    public function serviceProvider(): HasOne
    {
        return $this->hasOne(Provider::class, 'user_id');
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function customerAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class, 'customer_id');
    }
}
