<?php

namespace App\Policies;

use App\Models\Provider;
use App\Models\User;

class ProviderPolicy
{
    public function viewPayouts(User $user, Provider $provider): bool
    {
        return $user->isAdmin()
            || ($user->isProvider() && (int) $provider->user_id === (int) $user->id);
    }

    public function managePayouts(User $user, Provider $provider): bool
    {
        return $user->isAdmin();
    }
}
