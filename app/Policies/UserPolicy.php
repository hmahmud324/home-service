<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() && $user->is_active;
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin()
            && $user->is_active
            && (int) $user->id !== (int) $target->id;
    }
}
