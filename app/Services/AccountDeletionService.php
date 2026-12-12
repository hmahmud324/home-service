<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountDeletionService
{
    /**
     * Close a user's own account safely:
     * - blocks if they are the last active admin, have open orders, or have a non-zero provider balance,
     * - hard-deletes if they have no marketplace history (matching starter-kit expectations),
     * - deactivates (`is_active = false`) if any financial, order, or audit history exists.
     */
    public function close(User $user): string
    {
        return DB::transaction(function () use ($user): string {
            $admins = User::query()
                ->where('role', UserRole::Admin->value)
                ->lockForUpdate()
                ->get(['id', 'is_active']);

            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->isAdmin() && $locked->is_active && $admins->where('is_active', true)->where('id', '!=', $locked->id)->isEmpty()) {
                throw ValidationException::withMessages([
                    'account' => 'The platform must keep at least one active admin account.',
                ]);
            }

            $finalStatuses = [OrderStatus::Completed->value, OrderStatus::Cancelled->value];

            $hasOpenCustomerOrder = Order::query()
                ->where('customer_id', $locked->id)
                ->whereNotIn('status', $finalStatuses)
                ->exists();

            if ($hasOpenCustomerOrder) {
                throw ValidationException::withMessages([
                    'account' => 'Cancel or complete your active bookings before closing this account.',
                ]);
            }

            $provider = $locked->serviceProvider()->lockForUpdate()->first();

            if ($provider !== null) {
                $hasOpenProviderJob = Order::query()
                    ->where('provider_id', $provider->id)
                    ->whereNotIn('status', $finalStatuses)
                    ->exists();

                if ($hasOpenProviderJob) {
                    throw ValidationException::withMessages([
                        'account' => 'Complete or reassign your active provider jobs before closing this account.',
                    ]);
                }

                if (Money::toMinor((string) $provider->wallet_balance) !== 0) {
                    throw ValidationException::withMessages([
                        'account' => 'Settle your provider wallet balance before closing this account.',
                    ]);
                }
            }

            if ($this->hasMarketplaceHistory($locked, $provider !== null)) {
                $locked->forceFill(['is_active' => false])->save();

                return 'deactivated';
            }

            $locked->delete();

            return 'deleted';
        });
    }

    private function hasMarketplaceHistory(User $user, bool $hasProviderProfile): bool
    {
        if ($hasProviderProfile) {
            return true;
        }

        if (DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->exists()) {
            return true;
        }

        if (CustomerAddress::withTrashed()->where('customer_id', $user->id)->exists()) {
            return true;
        }

        $checks = [
            ['service_providers', 'reviewed_by'],
            ['orders', 'customer_id'],
            ['orders', 'cancelled_by_user_id'],
            ['order_status_logs', 'changed_by_user_id'],
            ['order_assignments', 'assigned_by_user_id'],
            ['coupon_usage', 'customer_id'],
            ['payments', 'collected_by_user_id'],
            ['provider_wallet_transactions', 'created_by_user_id'],
            ['reviews', 'customer_id'],
            ['disputes', 'opened_by_admin_id'],
            ['disputes', 'assigned_admin_id'],
            ['disputes', 'closed_by_admin_id'],
            ['dispute_events', 'actor_admin_id'],
            ['dispute_events', 'from_assigned_admin_id'],
            ['dispute_events', 'to_assigned_admin_id'],
            ['payment_refunds', 'created_by_admin_id'],
            ['admin_activity_logs', 'actor_admin_id'],
        ];

        foreach ($checks as [$table, $column]) {
            if (DB::table($table)->where($column, $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
