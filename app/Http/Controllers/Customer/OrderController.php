<?php

namespace App\Http\Controllers\Customer;

use App\Actions\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Order;
use App\Services\OrderReviewService;
use App\Services\SslCommerzPaymentService;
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
        $order->loadMissing('review');
        $details = OrderPresenter::detail($order, $request->user());
        $details['review'] = $order->review ? [
            'rating' => $order->review->rating,
            'comment' => $order->review->comment,
        ] : null;
        $details['can_review'] = $order->review === null && Gate::allows('review', $order);

        return Inertia::render('marketplace/customer/orders/Show', [
            'order' => $details,
        ]);
    }

    public function review(Request $request, Order $order, OrderReviewService $reviews): RedirectResponse
    {
        Gate::authorize('review', $order);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $reviews->submit($order, $request->user(), (int) $data['rating'], $data['comment'] ?? null);

        return back()->with('success', 'Thank you for reviewing your completed service.');
    }

    public function cancel(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('cancel', $order);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        $workflow->cancelOrder($order, $request->user(), $data['reason'] ?? 'Cancelled by customer');

        return back()->with('success', 'Your booking was cancelled.');
    }

    public function pay(Request $request, Order $order, SslCommerzPaymentService $payments): RedirectResponse
    {
        Gate::authorize('view', $order);

        try {
            return redirect()->away($payments->startCheckout($order, $request->user()));
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }
}
