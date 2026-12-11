<?php

namespace App\Policies;

use App\Models\CustomerAddress;
use App\Models\User;

class CustomerAddressPolicy
{
    public function update(User $user, CustomerAddress $address): bool
    {
        return (int) $address->customer_id === (int) $user->id;
    }

    public function delete(User $user, CustomerAddress $address): bool
    {
        return $this->update($user, $address);
    }
}
