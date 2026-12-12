<?php

namespace App\Http\Controllers\Provider;

use App\Actions\Orders\OrderWorkflow;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class JobController
{
    public function show(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);

        return Inertia::render('marketplace/provider/JobShow', [
            'order' => OrderPresenter::detail($order, $request->user()),
        ]);
    }

    public function accept(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('respond', $order);
        $workflow->acceptAssignment($order, $request->user());

        return back()->with('success', 'Job accepted.');
    }

    public function reject(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('respond', $order);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $workflow->rejectAssignment($order, $request->user(), $data['reason'] ?? null);

        return redirect()->route('provider.dashboard')->with('success', 'Job declined. It goes back to the admin for reassignment.');
    }

    public function start(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('start', $order);
        $workflow->startWork($order, $request->user());

        return back()->with('success', 'Work started.');
    }

    public function complete(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('complete', $order);
        $data = $request->validate([
            'cash_collected' => ['nullable', 'boolean'],
        ]);
        $workflow->completeOrder($order, $request->user(), (bool) ($data['cash_collected'] ?? false));

        return back()->with('success', 'Job marked as completed.');
    }
}
