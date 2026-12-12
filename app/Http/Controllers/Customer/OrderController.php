<?php

namespace App\Http\Controllers\Customer;

use App\Actions\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Dispute;
use App\Models\Order;
use App\Services\DisputeWorkflow;
use App\Services\OrderReviewService;
use App\Services\SslCommerzPaymentService;
use App\Support\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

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

    public function show(Request $request, Order $order, DisputeWorkflow $disputes): Response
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
            'can_submit_dispute' => $disputes->canCustomerOpen($order, $request->user()),
        ]);
    }

    public function submitDispute(Request $request, Order $order, DisputeWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('submit', [Dispute::class, $order]);

        $data = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:5000'],
            'evidence' => ['sometimes', 'array', 'max:5'],
            'evidence.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $files = $request->file('evidence', []);
        if (! is_array($files)) {
            throw new LogicException('Validated dispute evidence must be an array.');
        }

        /** @var list<UploadedFile> $evidence */
        $evidence = array_values($files);

        $workflow->openByCustomer(
            $order,
            $request->user(),
            $data['category'],
            $data['description'],
            $evidence,
        );

        return back()->with('success', __('Dispute submitted. An administrator will review it.'));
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
