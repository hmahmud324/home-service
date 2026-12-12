<?php

namespace App\Http\Controllers\Provider;

use App\Enums\VerificationStatus;
use App\Http\Controllers\Concerns\ResolvesProvider;
use App\Models\Category;
use App\Models\ServiceArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController
{
    use ResolvesProvider;

    public function edit(Request $request): Response
    {
        $provider = $this->provider($request);

        return Inertia::render('marketplace/provider/Profile', [
            'profile' => [
                'status' => $provider->verification_status->value,
                'notes' => $provider->verification_notes,
                'bio' => $provider->bio,
                'experience_years' => $provider->experience_years,
                // The raw NID is never sent to the browser; only the last 4 digits.
                'nid_last4' => $provider->nid_last4,
                'nid_locked' => $provider->verification_status === VerificationStatus::Approved,
                'service_ids' => $provider->services()->pluck('services.id')->all(),
                'area_ids' => $provider->areas()->pluck('service_areas.id')->all(),
            ],
            'categories' => Category::query()->active()
                ->with(['services' => fn ($q) => $q->where('is_active', true)->orderBy('name')->select(['id', 'category_id', 'name'])])
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'areas' => ServiceArea::query()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $provider = $this->provider($request);

        abort_if($provider->verification_status === VerificationStatus::Suspended, 403, 'Your account is suspended. Contact support.');

        $data = $request->validate([
            'bio' => ['nullable', 'string', 'max:1000'],
            'experience_years' => ['nullable', 'integer', 'between:0,60'],
            // Bangladesh NIDs are 10, 13 or 17 digits. DECISION REQUIRED: confirm accepted ID types.
            'nid' => ['nullable', 'string', 'regex:/^(\d{10}|\d{13}|\d{17})$/', function ($attribute, $value, $fail) use ($provider) {
                if ($value && $provider->verification_status === VerificationStatus::Approved) {
                    $fail('Your NID cannot be changed after approval. Contact support.');
                }
            }],
            'service_ids' => ['array'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('is_active', true)],
            'area_ids' => ['array'],
            'area_ids.*' => ['integer', Rule::exists('service_areas', 'id')->where('is_active', true)],
        ]);

        DB::transaction(function () use ($provider, $data) {
            $provider->fill(['bio' => $data['bio'] ?? null, 'experience_years' => $data['experience_years'] ?? null]);

            if (! empty($data['nid'])) {
                $provider->nid_encrypted = $data['nid'];          // encrypted by the model cast
                $provider->nid_last4 = substr($data['nid'], -4);
                $provider->submitted_at = now();

                // A rejected provider who re-submits goes back into the review queue.
                if ($provider->verification_status === VerificationStatus::Rejected) {
                    $provider->verification_status = VerificationStatus::Pending;
                }
            }

            $provider->save();

            $provider->services()->sync(collect((array) ($data['service_ids'] ?? []))->mapWithKeys(fn ($id) => [$id => ['is_active' => true]])->all());
            $provider->areas()->sync(collect((array) ($data['area_ids'] ?? []))->mapWithKeys(fn ($id) => [$id => ['is_active' => true]])->all());
        });

        return back()->with('success', 'Profile saved.');
    }
}
