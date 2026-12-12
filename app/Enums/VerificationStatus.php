<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    /**
     * Statuses an admin may move a provider to from this one.
     * (A rejected provider returns to Pending by re-submitting their own profile.)
     *
     * @return array<int, self>
     */
    public function adminTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Approved, self::Rejected],
            self::Rejected => [self::Approved],
            self::Approved => [self::Suspended],
            self::Suspended => [self::Approved],
        };
    }
}
