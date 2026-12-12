<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Turns an Order into the exact (and only the allowed) data a given viewer may see. */
class OrderPresenter
{
    /** @return array<string, mixed> */
    public static function status(OrderStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label()];
    }

    public static function slotLabel(?TimeSlot $slot): string
    {
        return $slot ? $slot->displayLabel() : '';
    }

    /**
     * Compact row for lists.
     *
     * @return array<string, mixed>
     */
    public static function summary(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'status' => self::status($order->status),
            'scheduled_date' => $order->scheduled_date->toDateString(),
            'time_slot' => self::slotLabel($order->timeSlot),
            'area' => $order->address_snapshot['area'] ?? null,
            'customer_name' => $order->relationLoaded('customer') ? $order->customer?->name : null,
            'provider_name' => $order->relationLoaded('provider') ? $order->provider?->user?->name : null,
            'total_amount' => $order->total_amount,
            'currency' => $order->currency,
            'created_at' => $order->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Order $order, User $viewer): array
    {
        $order->loadMissing(['items', 'timeSlot', 'customer:id,name,email', 'provider.user:id,name', 'statusLogs.changedBy:id,name', 'coupon:id,code', 'payment.collector:id,name', 'payment.attempts']);

        $isAdmin = $viewer->isAdmin();
        $snapshot = $order->address_snapshot ?? [];

        return [
            'order_number' => $order->order_number,
            'status' => self::status($order->status),
            'scheduled_date' => $order->scheduled_date->toDateString(),
            'time_slot' => self::slotLabel($order->timeSlot),
            'address' => [
                'label' => $snapshot['label'] ?? null,
                'address_line' => $snapshot['address_line'] ?? null,
                'landmark' => $snapshot['landmark'] ?? null,
                'unit' => $snapshot['unit'] ?? null,
                'instructions' => $snapshot['instructions'] ?? null,
                'area' => $snapshot['area'] ?? null,
                'contact_name' => $snapshot['contact_name'] ?? null,
                'contact_phone' => $snapshot['contact_phone'] ?? null,
            ],
            'items' => $order->items->map(fn ($i) => [
                'service_name' => $i->service_name,
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price_snapshot,
                'visiting_fee' => $i->visiting_fee_snapshot,
                'line_subtotal' => $i->line_subtotal,
            ])->values(),
            'subtotal' => $order->subtotal,
            'discount_amount' => $order->discount_amount,
            'total_amount' => $order->total_amount,
            'currency' => $order->currency,
            'payment_method' => $order->payment_method,
            'coupon_code' => $order->coupon?->code,
            'customer_notes' => $order->customer_notes,
            'cancellation_reason' => $order->cancellation_reason,
            'provider' => $order->provider ? [
                'id' => $order->provider->id,
                'name' => $order->provider->user?->name,
                'avg_rating' => $order->provider->avg_rating,
            ] : null,
            // Customer identity is only for staff and the assigned provider; email is admin-only.
            'customer' => ! $viewer->isCustomer() ? [
                'name' => $order->customer?->name,
                'email' => $isAdmin ? $order->customer?->email : null,
            ] : null,
            'platform_commission' => $isAdmin ? $order->platform_commission : null,
            'commission_rate' => $isAdmin ? $order->commission_rate_snapshot : null,
            'payment' => $order->payment ? [
                'method' => $order->payment->method,
                'status' => $order->payment->status,
                'amount' => $order->payment->amount,
                'currency' => $order->payment->currency,
                'paid_at' => $order->payment->paid_at?->toIso8601String(),
                'confirmed_by' => $isAdmin ? $order->payment->collector?->name : null,
                'attempts' => $isAdmin ? $order->payment->attempts->map(fn ($attempt) => [
                    'id' => $attempt->id,
                    'status' => $attempt->status,
                    'amount' => $attempt->amount,
                    'currency' => $attempt->currency,
                    'bank_transaction_id' => $attempt->bank_transaction_id,
                    'expires_at' => $attempt->expires_at->toIso8601String(),
                ])->values() : [],
            ] : null,
            'placed_at' => $order->created_at->toIso8601String(),
            'timeline' => $order->statusLogs->map(fn ($log) => [
                'from' => $log->old_status ? OrderStatus::from($log->old_status)->label() : null,
                'to' => OrderStatus::from($log->new_status)->label(),
                'at' => $log->created_at->toIso8601String(),
                'by' => $isAdmin ? $log->changedBy?->name : null,
                'reason' => $isAdmin ? $log->reason : null,
            ])->values(),
            'abilities' => self::abilities($order, $viewer),
        ];
    }

    /**
     * Hints for the UI. The server still re-checks every action.
     *
     * @return array<string, bool>
     */
    public static function abilities(Order $order, User $viewer): array
    {
        $gate = Gate::forUser($viewer);
        $status = $order->status;

        return [
            'cancel' => ! $status->isFinal() && $gate->allows('cancel', $order),
            'accept' => $status === OrderStatus::Assigned && $gate->allows('respond', $order),
            'reject' => $status === OrderStatus::Assigned && $gate->allows('respond', $order),
            'start' => $status === OrderStatus::Accepted && $gate->allows('start', $order),
            'complete' => $status === OrderStatus::InProgress && $gate->allows('complete', $order),
            'cash_collection_required' => $status === OrderStatus::InProgress
                && $gate->allows('complete', $order)
                && $order->payment_method === 'cash'
                && Money::toMinor((string) $order->total_amount) > 0,
            'pay_online' => $viewer->isCustomer()
                && (int) $order->customer_id === (int) $viewer->id
                && $order->payment_method === 'sslcommerz'
                && $status === OrderStatus::Pending
                && $order->created_at->copy()->addMinutes((int) config('sslcommerz.hold_minutes'))->isFuture()
                && $order->payment?->status === 'pending',
            'assign' => in_array($status, [OrderStatus::Pending, OrderStatus::ReassignmentRequired], true) && $gate->allows('assign', $order),
            'reassign' => in_array($status, [OrderStatus::Assigned, OrderStatus::Accepted], true) && $gate->allows('assign', $order),
        ];
    }
}
