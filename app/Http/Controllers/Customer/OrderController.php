<?php

namespace App\Http\Controllers\Customer;

use App\Actions\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController
{
    public function index(Request $request): Response
    {
        $tab = (string) $request->query('tab', 'all');
        $final = [OrderStatus::Completed->value, OrderStatus::Cancelled->value];

        $orders = Order::query()->where('customer_id', $request->user()->id)
            ->with(['timeSlot', 'provider.user:id,name'])
            ->when($tab === 'active', fn ($q) => $q->whereNotIn('status', $final))
            ->when($tab === 'completed', fn ($q) => $q->where('status', OrderStatus::Completed->value))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', OrderStatus::Cancelled->value))
            ->orderByDesc('created_at')
            ->paginate(10)->withQueryString()
            ->through(fn (Order $o) => OrderPresenter::summary($o));

        return Inertia::render('marketplace/customer/orders/Index', ['orders' => $orders, 'tab' => $tab]);
    }

    public function show(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);

        return Inertia::render('marketplace/customer/orders/Show', [
            'order' => OrderPresenter::detail($order, $request->user()),
        ]);
    }

    public function cancel(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('cancel', $order);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        $workflow->cancelOrder($order, $request->user(), $data['reason'] ?? 'Cancelled by customer');

        return back()->with('success', 'Your booking was cancelled.');
    }
}
