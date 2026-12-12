<?php

namespace App\Http\Controllers\Provider;

use App\Enums\OrderStatus;
use App\Http\Controllers\Concerns\ResolvesProvider;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    use ResolvesProvider;

    public function __invoke(Request $request): Response
    {
        $provider = $this->provider($request);
        $final = [OrderStatus::Completed->value, OrderStatus::Cancelled->value];

        $base = Order::query()->where('provider_id', $provider->id)->with(['timeSlot']);

        return Inertia::render('marketplace/provider/Dashboard', [
            'profile' => [
                'status' => $provider->verification_status->value,
                'notes' => $provider->verification_notes,
                'has_nid' => $provider->nid_last4 !== null,
                'avg_rating' => $provider->avg_rating,
                'wallet_balance' => $provider->wallet_balance,
                'services_count' => $provider->services()->count(),
                'areas_count' => $provider->areas()->count(),
            ],
            'activeJobs' => (clone $base)->whereNotIn('status', $final)->orderBy('scheduled_date')->get()
                ->map(fn (Order $o) => OrderPresenter::summary($o)),
            'pastJobs' => (clone $base)->whereIn('status', $final)->orderByDesc('scheduled_date')->limit(20)->get()
                ->map(fn (Order $o) => OrderPresenter::summary($o)),
        ]);
    }
}
