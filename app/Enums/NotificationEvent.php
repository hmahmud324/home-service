<?php

namespace App\Enums;

/**
 * The marketplace events that produce a notification. Stored in the database payload so the
 * in-app list can style/link each row without parsing the message text.
 */
enum NotificationEvent: string
{
    case OrderPlaced = 'order_placed';
    case ProviderAssigned = 'provider_assigned';
    case OrderReassigned = 'order_reassigned';
    case AssignmentAccepted = 'assignment_accepted';
    case AssignmentDeclined = 'assignment_declined';
    case OrderNeedsReassignment = 'order_needs_reassignment';
    case WorkStarted = 'work_started';
    case OrderCompleted = 'order_completed';
    case OrderCancelled = 'order_cancelled';
    case RefundRecorded = 'refund_recorded';
    case VerificationDecided = 'verification_decided';
    case DisputeOpened = 'dispute_opened';
}
