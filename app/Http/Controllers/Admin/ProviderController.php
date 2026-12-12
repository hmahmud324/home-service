<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VerificationStatus;
use App\Models\Provider;
use App\Services\MarketplaceNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function show(Provider $provider): Response
    {
        $provider->load(['user:id,name,email,phone', 'services:id,name', 'areas:id,name', 'reviewer:id,name']);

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
        ]);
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
