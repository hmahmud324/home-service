<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Concerns\ResolvesProvider;
use App\Models\ProviderWalletTransaction;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WalletController
{
    use ResolvesProvider;

    public function __invoke(Request $request): Response
    {
        $provider = $this->provider($request);
        $provider->refresh();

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

        return Inertia::render('marketplace/provider/Wallet', [
            'wallet' => [
                'balance_due' => $provider->wallet_balance,
                'currency' => config('marketplace.currency'),
            ],
            'transactions' => $transactions,
        ]);
    }
}
