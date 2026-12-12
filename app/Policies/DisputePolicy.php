<?php

namespace App\Policies;

use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;

class DisputePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function submit(User $user, Order $order): bool
    {
        return $user->isCustomer()
            && (int) $order->customer_id === (int) $user->id;
    }

    public function update(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin();
    }
}
