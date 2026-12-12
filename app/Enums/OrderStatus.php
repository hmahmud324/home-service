<?php

namespace App\Enums;

/**
 * The single source of truth for the order state graph (spec section 4.8).
 * Only OrderWorkflow changes order status; the database trigger logs every change.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Assigned = 'assigned';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case ReassignmentRequired = 'reassignment_required';

    /** @return array<int, self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Assigned, self::Cancelled],
            self::Assigned => [self::Accepted, self::ReassignmentRequired, self::Cancelled],
            self::Accepted => [self::InProgress, self::ReassignmentRequired, self::Cancelled],
            self::InProgress => [self::Completed, self::Cancelled],
            self::ReassignmentRequired => [self::Assigned, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }

    /**
     * Statuses in which an assigned provider occupies their time slot.
     *
     * @return list<string>
     */
    public static function slotHolding(): array
    {
        return [self::Assigned->value, self::Accepted->value, self::InProgress->value];
    }

    /**
     * Statuses that are waiting for a provider.
     *
     * @return list<string>
     */
    public static function waitingForProvider(): array
    {
        return [self::Pending->value, self::ReassignmentRequired->value];
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
