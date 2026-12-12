<?php

namespace App\Policies;

use App\Models\ProviderUnavailability;
use App\Models\User;

/** A provider may only remove their own calendar blocks. */
class ProviderUnavailabilityPolicy
{
    public function delete(User $user, ProviderUnavailability $block): bool
    {
        return $user->isProvider()
            && (int) $user->serviceProvider?->id === (int) $block->provider_id;
    }
}
