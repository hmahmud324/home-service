<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AdminActivityLog::class);

        $action = trim((string) $request->query('action', ''));

        $logs = AdminActivityLog::query()
            ->with('actor:id,name,email')
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AdminActivityLog $log) => [
                'id' => $log->id,
                'actor' => $log->actor?->name,
                'actor_email' => $log->actor?->email,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'details' => $log->details,
                'method' => $log->method,
                'response_status' => $log->response_status,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('marketplace/admin/ActivityLog', [
            'logs' => $logs,
            'filters' => ['action' => $action],
        ]);
    }
}
