<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order;
use App\Services\CashRefundService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RefundController
{
    public function store(Request $request, Order $order, CashRefundService $refunds): RedirectResponse
    {
        Gate::authorize('refund', $order);

        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'commissionable_amount' => ['required', 'decimal:0,2', 'gte:0'],
            'reason' => ['required', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $refunds->record(
            $order,
            $request->user(),
            Money::toMinor($data['amount']),
            Money::toMinor($data['commissionable_amount']),
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'Cash refund recorded.');
    }
}
