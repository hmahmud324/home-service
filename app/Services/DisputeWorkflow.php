<?php

namespace App\Services;

use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;

class DisputeWorkflow
{
    public function open(Order $order, User $admin, string $category, string $description): Dispute
    {
        return DB::transaction(function () use ($order, $admin, $category, $description) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            AuditContext::set($admin, 'Dispute opened');

            return Dispute::forceCreate([
                'order_id' => $order->id,
                'opened_by_admin_id' => $admin->id,
                'category' => $category,
                'description' => $description,
                'status' => DisputeStatus::Open,
            ]);
        });
    }

    public function update(
        Dispute $dispute,
        User $admin,
        DisputeStatus $status,
        ?int $assignedAdminId,
        ?string $resolutionNotes,
    ): Dispute {
        return DB::transaction(function () use ($dispute, $admin, $status, $assignedAdminId, $resolutionNotes) {
            $dispute = Dispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $currentAssigneeId = $dispute->assigned_admin_id !== null
                ? (int) $dispute->assigned_admin_id
                : null;
            $assignmentChanged = $currentAssigneeId !== $assignedAdminId;
            $statusChanged = $dispute->status !== $status;
            $notesChanged = $dispute->resolution_notes !== $resolutionNotes;

            if (! $assignmentChanged && ! $statusChanged && ! $notesChanged) {
                return $dispute;
            }

            $closingNow = $status->isClosed() && $statusChanged;
            AuditContext::set($admin, 'Dispute updated');

            $dispute->forceFill([
                'status' => $status,
                'assigned_admin_id' => $assignedAdminId,
                'resolution_notes' => $resolutionNotes,
                'closed_by_admin_id' => $status->isClosed()
                    ? ($closingNow ? $admin->id : $dispute->closed_by_admin_id)
                    : null,
                'closed_at' => $status->isClosed()
                    ? ($closingNow ? now() : $dispute->closed_at)
                    : null,
            ])->save();

            return $dispute->refresh();
        });
    }
}
