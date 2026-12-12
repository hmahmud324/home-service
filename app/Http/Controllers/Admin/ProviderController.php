<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VerificationStatus;
use App\Models\Provider;
use App\Models\ProviderWalletTransaction;
use App\Services\MarketplaceNotifier;
use App\Services\ProviderCommissionSettlementService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProviderController
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'pending');

        $providers = Provider::query()->with('user:id,name,email,phone')
            ->withCount(['services', 'areas'])
            ->when(VerificationStatus::tryFrom($status), fn ($q) => $q->where('verification_status', $status))
            ->orderByRaw('submitted_at DESC NULLS LAST')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (Provider $p) => [
                'id' => $p->id,
                'name' => $p->user?->name,
                'email' => $p->user?->email,
                'status' => $p->verification_status->value,
                'submitted_at' => $p->submitted_at?->toIso8601String(),
                'has_nid' => $p->nid_last4 !== null,
                'services_count' => $p->services_count,
                'areas_count' => $p->areas_count,
            ]);

        return Inertia::render('marketplace/admin/Providers', [
            'providers' => $providers,
            'status' => $status,
            'statuses' => collect(VerificationStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    public function show(Request $request, Provider $provider): Response
    {
        $provider->refresh();
        $provider->load(['user:id,name,email,phone', 'services:id,name', 'areas:id,name', 'reviewer:id,name']);

        $transactions = ProviderWalletTransaction::query()
            ->where('provider_id', $provider->id)
            ->with(['order:id,order_number', 'createdBy:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->through(fn (ProviderWalletTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'reference' => $transaction->reference,
                'order_number' => $transaction->order?->order_number,
                'method' => $transaction->settlement_method,
                'external_reference' => $transaction->external_reference,
                'description' => $transaction->description,
                'created_by' => $transaction->createdBy?->name,
                'created_at' => $transaction->created_at->toIso8601String(),
            ]);

        return Inertia::render('marketplace/admin/ProviderShow', [
            'provider' => [
                'id' => $provider->id,
                'name' => $provider->user?->name,
                'email' => $provider->user?->email,
                'phone' => $provider->user?->phone,
                'status' => $provider->verification_status->value,
                'bio' => $provider->bio,
                'experience_years' => $provider->experience_years,
                // Only the last 4 digits are exposed. A full, audited "reveal NID" action is a later task.
                'nid_last4' => $provider->nid_last4,
                'submitted_at' => $provider->submitted_at?->toIso8601String(),
                'reviewed_at' => $provider->reviewed_at?->toIso8601String(),
                'reviewed_by' => $provider->reviewer?->name,
                'notes' => $provider->verification_notes,
                'services' => $provider->services->pluck('name'),
                'areas' => $provider->areas->pluck('name'),
                'avg_rating' => $provider->avg_rating,
                'next_statuses' => collect($provider->verification_status->adminTransitions())
                    ->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->values(),
            ],
            'wallet' => [
                'balance_due' => $provider->wallet_balance,
                'currency' => config('marketplace.currency'),
                'can_settle' => Money::toMinor((string) $provider->wallet_balance) > 0,
                'settlement_key' => (string) Str::uuid(),
                'transactions' => $transactions,
            ],
        ]);
    }

    public function settleCommission(
        Request $request,
        Provider $provider,
        ProviderCommissionSettlementService $settlements,
    ): RedirectResponse {
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'mobile_money'])],
            'external_reference' => [
                'nullable',
                'string',
                'max:120',
                Rule::requiredIf(fn () => $request->input('method') !== 'cash'),
            ],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $settlements->record(
            $provider,
            $request->user(),
            Money::toMinor($data['amount']),
            $data['method'],
            $data['external_reference'] ?? null,
            $data['idempotency_key'],
        );

        return back()->with('success', 'Commission settlement recorded.');
    }

    public function updateStatus(Request $request, Provider $provider, MarketplaceNotifier $notifier): RedirectResponse
    {
        $allowed = array_map(fn (VerificationStatus $s) => $s->value, $provider->verification_status->adminTransitions());

        $data = $request->validate([
            'status' => ['required', Rule::in($allowed)],
            'notes' => ['nullable', 'string', 'max:1000', Rule::requiredIf(fn () => in_array($request->input('status'), ['rejected', 'suspended'], true))],
        ]);

        $target = VerificationStatus::from($data['status']);
        $notes = $data['notes'] ?? null;
        $notes = is_string($notes) ? $notes : null;

        if ($target === VerificationStatus::Approved && $provider->nid_last4 === null) {
            return back()->withErrors(['status' => 'This provider has not submitted an NID yet.']);
        }

        $provider->forceFill([
            'verification_status' => $target,
            'verification_notes' => $notes,
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()->id,
        ])->save();

        // The status is saved (committed) already, so it is safe to tell the provider now.
        $notifier->verificationDecided($provider, $target, $notes);

        return back()->with('success', "Provider marked {$target->label()}.");
    }
}
