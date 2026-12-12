<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BookingException;
use App\Models\GatewayRefundAttempt;
use App\Models\Order;
use App\Services\CashRefundService;
use App\Services\SslCommerzRefundService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RefundController
{
    public function store(
        Request $request,
        Order $order,
        CashRefundService $cashRefunds,
        SslCommerzRefundService $gatewayRefunds,
    ): RedirectResponse {
        Gate::authorize('refund', $order);

        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'commissionable_amount' => ['required', 'decimal:0,2', 'gte:0'],
            'reason' => ['required', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
            'payment_attempt_id' => [$order->payment_method === 'sslcommerz' ? 'required' : 'nullable', 'integer'],
        ]);

        if ($order->payment_method === 'sslcommerz') {
            $gatewayRefunds->initiate(
                $order,
                $request->user(),
                (int) $data['payment_attempt_id'],
                Money::toMinor($data['amount']),
                Money::toMinor($data['commissionable_amount']),
                $data['reason'],
                $data['idempotency_key'],
            );

            return back()->with('success', 'SSLCOMMERZ refund request submitted. The payment ledger will update only after the gateway confirms it.');
        }

        $cashRefunds->record(
            $order,
            $request->user(),
            Money::toMinor($data['amount']),
            Money::toMinor($data['commissionable_amount']),
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'Cash refund recorded.');
    }

    public function reconcile(Request $request, Order $order, GatewayRefundAttempt $gatewayRefundAttempt, SslCommerzRefundService $refunds): RedirectResponse
    {
        Gate::authorize('refund', $order);

        if ((int) $gatewayRefundAttempt->payment->order_id !== (int) $order->id) {
            throw new BookingException('This refund attempt does not belong to the selected order.');
        }

        $refunds->reconcile($gatewayRefundAttempt, $request->user());

        return back()->with('success', 'The SSLCOMMERZ refund status was checked.');
    }
}
