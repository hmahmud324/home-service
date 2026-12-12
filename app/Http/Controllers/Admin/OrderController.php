<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use App\Models\Dispute;
use App\Models\GatewayRefundAttempt;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\Provider;
use App\Services\ProviderEligibility;
use App\Support\Money;
use App\Support\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $orders = Order::query()->with(['timeSlot', 'customer:id,name', 'provider.user:id,name'])
            ->when(OrderStatus::tryFrom($status), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where('order_number', 'ILIKE', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('created_at')
            ->paginate(15)->withQueryString()
            ->through(fn (Order $o) => OrderPresenter::summary($o));

        return Inertia::render('marketplace/admin/Orders', [
            'orders' => $orders,
            'filters' => ['status' => $status, 'q' => $search],
            'statuses' => collect(OrderStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    public function show(Request $request, Order $order, ProviderEligibility $eligibility): Response
    {
        $order->load(['items', 'payment.refunds.createdByAdmin:id,name', 'payment.attempts.refundAttempts.createdByAdmin:id,name']);
        $detail = OrderPresenter::detail($order, $request->user());
        $disputes = Dispute::query()
            ->where('order_id', $order->id)
            ->with(['openedBy:id,name', 'assignedAdmin:id,name'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Dispute $dispute) => [
                'id' => $dispute->id,
                'category' => $dispute->category,
                'status' => $dispute->status->value,
                'opened_by' => $dispute->openedBy?->name,
                'assigned_admin' => $dispute->assignedAdmin?->name,
                'created_at' => $dispute->created_at->toIso8601String(),
            ])->values();

        $candidates = [];
        $payment = $order->payment;
        $commissionableBaseMinor = max(
            0,
            $order->items->reduce(
                fn (int $sum, $item) => $sum + Money::toMinor((string) $item->unit_price_snapshot) * (int) $item->quantity,
                0,
            ) - Money::toMinor((string) $order->discount_amount),
        );
        $refundedAmountMinor = $payment?->refunds->reduce(
            fn (int $sum, $refund) => $sum + Money::toMinor((string) $refund->amount),
            0,
        ) ?? 0;
        $commissionableRefundedMinor = $payment?->refunds->reduce(
            fn (int $sum, $refund) => $sum + Money::toMinor((string) $refund->commissionable_amount),
            0,
        ) ?? 0;
        $hasResolvedDispute = Dispute::query()
            ->where('order_id', $order->id)
            ->where('status', 'resolved')
            ->exists();
        $onlineAttempts = $payment?->attempts
            ->where('status', 'paid')
            ->map(function (PaymentAttempt $attempt): array {
                $refunded = Money::toMinor((string) PaymentRefund::query()->where('payment_attempt_id', $attempt->id)->sum('amount'));
                $pending = Money::toMinor((string) GatewayRefundAttempt::query()
                    ->where('payment_attempt_id', $attempt->id)
                    ->where('status', 'pending')
                    ->sum('amount'));

                return [
                    'id' => $attempt->id,
                    'amount' => $attempt->amount,
                    'bank_transaction_id' => $attempt->bank_transaction_id,
                    'remaining_amount' => Money::fromMinor(max(0, Money::toMinor((string) $attempt->amount) - $refunded - $pending)),
                    'refunds' => $attempt->refundAttempts->map(fn (GatewayRefundAttempt $refund) => [
                        'id' => $refund->id,
                        'amount' => $refund->amount,
                        'status' => $refund->status,
                        'refund_reference' => $refund->refund_reference,
                        'reason' => $refund->reason,
                        'admin' => $refund->createdByAdmin?->name,
                        'created_at' => $refund->created_at->toIso8601String(),
                    ])->values(),
                ];
            })->values() ?? collect();
        $remainingRefundMinor = $payment?->method === 'sslcommerz'
            ? $onlineAttempts->sum(fn ($attempt) => Money::toMinor($attempt['remaining_amount']))
            : ($payment ? max(0, Money::toMinor((string) $payment->amount) - $refundedAmountMinor) : 0);
        $remainingCommissionableMinor = max(0, $commissionableBaseMinor - $commissionableRefundedMinor);
        $canRecordRefund = $payment !== null
            && in_array($payment->status, ['paid', 'partially_refunded'], true)
            && $remainingRefundMinor > 0
            && ($order->status === OrderStatus::Cancelled || $hasResolvedDispute);

        if ($detail['abilities']['assign'] || $detail['abilities']['reassign']) {
            $candidates = $eligibility
                ->eligibleProviders(
                    $order->items->pluck('service_id')->all(),
                    (int) $order->service_area_id,
                    $order->scheduled_date->toDateString(),
                    (int) $order->time_slot_id,
                    $order->provider_id ? (int) $order->provider_id : null,
                )
                ->with('user:id,name')->get()
                ->map(fn (Provider $p) => [
                    'id' => $p->id,
                    'name' => $p->user?->name,
                    'avg_rating' => $p->avg_rating,
                    'experience_years' => $p->experience_years,
                ])->values();
        }

        return Inertia::render('marketplace/admin/OrderShow', [
            'order' => $detail,
            'candidates' => $candidates,
            'disputes' => $disputes,
            'refunds' => [
                'can_record' => $canRecordRefund,
                'method' => $payment?->method,
                'remaining_amount' => Money::fromMinor($remainingRefundMinor),
                'remaining_commissionable_amount' => Money::fromMinor($remainingCommissionableMinor),
                'gateway_attempts' => $onlineAttempts,
                'entries' => $payment?->refunds->map(fn (PaymentRefund $refund) => [
                    'id' => $refund->id,
                    'amount' => $refund->amount,
                    'commissionable_amount' => $refund->commissionable_amount,
                    'commission_reversed_amount' => $refund->commission_reversed_amount,
                    'reason' => $refund->reason,
                    'gateway_refund_reference' => $refund->gateway_refund_reference,
                    'admin' => $refund->createdByAdmin?->name,
                    'created_at' => $refund->created_at->toIso8601String(),
                ])->values() ?? collect(),
            ],
        ]);
    }

    public function assign(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['provider_id' => ['required', 'integer', 'exists:service_providers,id']]);

        $workflow->assignProvider($order, Provider::findOrFail((int) $data['provider_id']), $request->user());

        return back()->with('success', 'Provider assigned.');
    }

    public function reassign(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:service_providers,id'],
            'reason' => ['required', 'string', 'max:300'],
        ]);

        $workflow->reassignProvider($order, Provider::findOrFail((int) $data['provider_id']), $request->user(), $data['reason']);

        return back()->with('success', 'Provider reassigned.');
    }

    public function cancel(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        $workflow->cancelOrder($order, $request->user(), $data['reason']);

        return back()->with('success', 'Order cancelled.');
    }
}
