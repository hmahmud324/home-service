<?php

namespace App\Http\Controllers\Customer;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $upcoming = Order::query()->where('customer_id', $user->id)
            ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])
            ->with(['timeSlot', 'provider.user:id,name'])
            ->orderBy('scheduled_date')->limit(5)->get()
            ->map(fn (Order $o) => OrderPresenter::summary($o));

        return Inertia::render('marketplace/customer/Dashboard', [
            'upcoming' => $upcoming,
            'orderCount' => Order::query()->where('customer_id', $user->id)->count(),
            'addressCount' => $user->customerAddresses()->count(),
        ]);
    }
}
