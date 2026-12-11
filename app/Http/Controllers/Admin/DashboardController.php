<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(): Response
    {
        $byStatus = Order::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $completed = Order::query()->where('status', OrderStatus::Completed->value);
        $today = Carbon::now(config('marketplace.timezone'))->toDateString();

        return Inertia::render('marketplace/admin/Dashboard', [
            'metrics' => [
                'customers' => User::query()->where('role', UserRole::Customer->value)->count(),
                'providers' => Provider::query()->where('verification_status', VerificationStatus::Approved->value)->count(),
                'pending_providers' => Provider::query()->where('verification_status', VerificationStatus::Pending->value)->whereNotNull('submitted_at')->count(),
                'orders_today' => Order::query()->where('scheduled_date', $today)->count(),
                'awaiting_provider' => Order::query()->whereIn('status', OrderStatus::waitingForProvider())->count(),
                'completed_revenue' => Money::fromMinor(Money::toMinor((string) ($completed->sum('total_amount') ?? 0))),
                'completed_commission' => Money::fromMinor(Money::toMinor((string) ($completed->sum('platform_commission') ?? 0))),
            ],
            'ordersByStatus' => collect(OrderStatus::cases())->map(fn (OrderStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
                'total' => (int) ($byStatus[$s->value] ?? 0),
            ])->values(),
        ]);
    }
}
