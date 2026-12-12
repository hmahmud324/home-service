<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProviderWalletTransaction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use LogicException;

class CashPaymentService
{
    public function recordCompletedOrder(Order $order, User $collector): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Cash payment recording must run inside the order transaction.');
        }

        if ($order->status !== OrderStatus::Completed || $order->provider_id === null) {
            throw new LogicException('Cash payment can only be recorded for a completed, assigned order.');
        }

        Payment::forceCreate([
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'status' => 'paid',
            'collected_by_user_id' => $collector->id,
            'paid_at' => now(),
        ]);

        $commission = Money::toMinor((string) $order->platform_commission);

        if ($commission > 0) {
            ProviderWalletTransaction::forceCreate([
                'provider_id' => $order->provider_id,
                'order_id' => $order->id,
                'created_by_user_id' => $collector->id,
                'type' => 'commission_due',
                'amount' => Money::fromMinor($commission),
                'currency' => $order->currency,
                'reference' => "order:{$order->id}:commission-due",
                'description' => "Commission due for order {$order->order_number}",
            ]);
        }
    }
}
