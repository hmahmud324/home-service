<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\BookingException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminUserManagementService
{
    public function update(User $admin, User $target, UserRole $role, bool $isActive): User
    {
        return DB::transaction(function () use ($admin, $target, $role, $isActive) {
            $admins = User::query()->where('role', UserRole::Admin->value)
                ->lockForUpdate()->get(['id', 'is_active']);
            $actor = User::query()->lockForUpdate()->findOrFail($admin->id);
            $target = User::query()->lockForUpdate()->findOrFail($target->id);

            if (! $actor->isAdmin() || ! $actor->is_active) {
                throw new BookingException('Only an active admin can manage user access.');
            }

            if ((int) $actor->id === (int) $target->id) {
                throw new BookingException('You cannot change your own role or account access.');
            }

            if ($role === UserRole::Provider && ! $target->serviceProvider()->exists()) {
                throw new BookingException('A user must complete provider onboarding before receiving the provider role.');
            }

            $removingActiveAdmin = $target->isAdmin()
                && $target->is_active
                && ($role !== UserRole::Admin || ! $isActive);

            if ($removingActiveAdmin && $admins->where('is_active', true)->count() <= 1) {
                throw new BookingException('The platform must keep at least one active admin account.');
            }

            if ($target->role === $role && $target->is_active === $isActive) {
                return $target;
            }

            $target->forceFill([
                'role' => $role,
                'is_active' => $isActive,
            ])->save();

            return $target->refresh();
        });
    }
}
