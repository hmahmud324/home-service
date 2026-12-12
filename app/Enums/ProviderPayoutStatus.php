<?php

namespace App\Enums;

enum ProviderPayoutStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }
}
