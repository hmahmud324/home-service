<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Concerns\ResolvesProvider;
use App\Models\ProviderPayout;
use App\Models\ProviderPayoutReturn;
use App\Models\ProviderWalletTransaction;
use App\Services\ProviderPayoutService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WalletController
{
    use ResolvesProvider;

    public function __invoke(Request $request, ProviderPayoutService $payouts): Response
    {
        $provider = $this->provider($request);
        $provider->refresh();
        Gate::authorize('viewPayouts', $provider);

        $transactions = ProviderWalletTransaction::query()
            ->where('provider_id', $provider->id)
            ->with('order:id,order_number')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (ProviderWalletTransaction $transaction) => [
                'id' => $transaction->id,
                'order_number' => $transaction->order?->order_number,
                'type' => $transaction->type,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'reference' => $transaction->reference,
                'method' => $transaction->settlement_method,
                'external_reference' => $transaction->external_reference,
                'description' => $transaction->description,
                'created_at' => $transaction->created_at->toIso8601String(),
            ]);

        $payoutRecords = ProviderPayout::query()
            ->where('provider_id', $provider->id)
            ->with(['returns', 'events'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->through(fn (ProviderPayout $payout) => [
                'id' => $payout->id,
                'amount' => $payout->amount,
                'currency' => $payout->currency,
                'method' => $payout->method,
                'status' => $payout->status->value,
                'external_reference' => $payout->external_reference,
                'failure_reason' => $payout->events
                    ->last(fn ($event) => $event->event_type === 'failed')
                    ?->note,
                'created_at' => $payout->created_at->toIso8601String(),
                'paid_at' => $payout->paid_at?->toIso8601String(),
                'returned_amount' => Money::fromMinor($payout->returns
                    ->sum(fn (ProviderPayoutReturn $return) => Money::toMinor((string) $return->amount))),
            ]);

        return Inertia::render('marketplace/provider/Wallet', [
            'wallet' => [
                'balance_due' => $provider->wallet_balance,
                'currency' => config('marketplace.currency'),
            ],
            'payouts' => [
                ...$payouts->summary($provider),
                'records' => $payoutRecords,
            ],
            'transactions' => $transactions,
        ]);
    }
}
