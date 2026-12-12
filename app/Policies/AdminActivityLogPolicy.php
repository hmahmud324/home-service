<?php

namespace App\Policies;

use App\Models\User;

class AdminActivityLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() && $user->is_active;
    }
}
