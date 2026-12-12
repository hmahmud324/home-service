<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DisputeStatus;
use App\Enums\UserRole;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\Order;
use App\Models\User;
use App\Services\DisputeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DisputeController
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Dispute::class);

        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));
        $statusFilter = DisputeStatus::tryFrom($status);

        $disputes = Dispute::query()
            ->with(['order:id,order_number,customer_id', 'order.customer:id,name', 'assignedAdmin:id,name'])
            ->when($statusFilter, fn ($query) => $query->where('status', $statusFilter->value))
            ->when($search !== '', function ($query) use ($search) {
                $pattern = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($query) use ($pattern) {
                    $query->where('category', 'ILIKE', $pattern)
                        ->orWhere('description', 'ILIKE', $pattern)
                        ->orWhereHas('order', fn ($order) => $order->where('order_number', 'ILIKE', $pattern));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Dispute $dispute) => [
                'id' => $dispute->id,
                'order_number' => $dispute->order?->order_number,
                'customer_name' => $dispute->order?->customer?->name,
                'category' => $dispute->category,
                'status' => $dispute->status->value,
                'assigned_admin' => $dispute->assignedAdmin?->name,
                'created_at' => $dispute->created_at->toIso8601String(),
            ]);

        return Inertia::render('marketplace/admin/Disputes', [
            'disputes' => $disputes,
            'filters' => ['status' => $statusFilter->value ?? '', 'q' => $search],
            'statuses' => collect(DisputeStatus::cases())
                ->map(fn (DisputeStatus $disputeStatus) => [
                    'value' => $disputeStatus->value,
                    'label' => $disputeStatus->label(),
                ]),
        ]);
    }

    public function show(Dispute $dispute): Response
    {
        Gate::authorize('view', $dispute);

        $dispute->load([
            'order.customer:id,name',
            'order.provider.user:id,name',
            'openedBy:id,name',
            'openedByCustomer:id,name',
            'assignedAdmin:id,name',
            'closedBy:id,name',
            'events.actor:id,name',
            'events.previousAssignee:id,name',
            'events.newAssignee:id,name',
            'evidence.uploadedBy:id,name',
        ]);

        return Inertia::render('marketplace/admin/DisputeShow', [
            'dispute' => [
                'id' => $dispute->id,
                'order' => [
                    'order_number' => $dispute->order?->order_number,
                    'status' => $dispute->order?->status->value,
                    'customer_name' => $dispute->order?->customer?->name,
                    'provider_name' => $dispute->order?->provider?->user?->name,
                ],
                'opened_by' => $dispute->opened_by_customer_id !== null
                    ? $dispute->openedByCustomer->name
                    : $dispute->openedBy->name,
                'assigned_admin_id' => $dispute->assigned_admin_id,
                'assigned_admin' => $dispute->assignedAdmin?->name,
                'closed_by' => $dispute->closedBy?->name,
                'category' => $dispute->category,
                'description' => $dispute->description,
                'status' => $dispute->status->value,
                'resolution_notes' => $dispute->resolution_notes,
                'closed_at' => $dispute->closed_at?->toIso8601String(),
                'created_at' => $dispute->created_at->toIso8601String(),
                'evidence' => $dispute->evidence->map(fn (DisputeEvidence $evidence) => [
                    'id' => $evidence->id,
                    'name' => $evidence->original_name,
                    'mime_type' => $evidence->mime_type,
                    'size_bytes' => $evidence->file_size_bytes,
                    'uploaded_by' => $evidence->uploadedBy?->name,
                    'url' => route('admin.disputes.evidence', [$dispute, $evidence]),
                ])->values(),
                'events' => $dispute->events->map(fn ($event) => [
                    'id' => $event->id,
                    'type' => $event->event_type,
                    'actor' => $event->actor?->name,
                    'from_status' => $event->from_status
                        ? DisputeStatus::from($event->from_status)->label()
                        : null,
                    'to_status' => DisputeStatus::from($event->to_status)->label(),
                    'from_assigned_admin' => $event->previousAssignee?->name,
                    'to_assigned_admin' => $event->newAssignee?->name,
                    'resolution_notes' => $event->resolution_notes,
                    'note' => $event->note,
                    'created_at' => $event->created_at->toIso8601String(),
                ])->values(),
            ],
            'statuses' => collect(DisputeStatus::cases())
                ->map(fn (DisputeStatus $status) => [
                    'value' => $status->value,
                    'label' => $status->label(),
                ]),
            'admins' => User::query()->where('role', UserRole::Admin->value)
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function evidence(Dispute $dispute, DisputeEvidence $evidence): StreamedResponse
    {
        Gate::authorize('view', $dispute);
        abort_unless((int) $evidence->dispute_id === (int) $dispute->id, 404);

        return Storage::disk('local')->response(
            $evidence->storage_path,
            $evidence->original_name,
            [
                'Content-Type' => $evidence->mime_type,
                'Content-Disposition' => 'inline',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function store(Request $request, Order $order, DisputeWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('create', Dispute::class);

        $data = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        $workflow->open($order, $request->user(), $data['category'], $data['description']);

        return back()->with('success', 'Dispute opened for this order.');
    }

    public function update(Request $request, Dispute $dispute, DisputeWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('update', $dispute);

        $data = $request->validate([
            'status' => ['required', Rule::enum(DisputeStatus::class)],
            'assigned_admin_id' => [
                'present',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('role', UserRole::Admin->value),
            ],
            'resolution_notes' => ['present', 'nullable', 'string', 'max:5000'],
        ]);

        $assignedAdminId = $data['assigned_admin_id'] ?? null;

        $workflow->update(
            $dispute,
            $request->user(),
            DisputeStatus::from($data['status']),
            $assignedAdminId !== null ? (int) $assignedAdminId : null,
            $data['resolution_notes'] ?? null,
        );

        return back()->with('success', 'Dispute updated.');
    }
}
