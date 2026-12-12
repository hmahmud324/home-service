<?php

namespace App\Services;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\Order;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DisputeWorkflow
{
    public function __construct(private readonly MarketplaceNotifier $notifier) {}

    public function open(Order $order, User $admin, string $category, string $description): Dispute
    {
        return DB::transaction(function () use ($order, $admin, $category, $description) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            AuditContext::set($admin, 'Dispute opened');

            return Dispute::forceCreate([
                'order_id' => $order->id,
                'opened_by_admin_id' => $admin->id,
                'opened_by_customer_id' => null,
                'category' => $category,
                'description' => $description,
                'status' => DisputeStatus::Open,
            ]);
        });
    }

    public function canCustomerOpen(Order $order, User $customer): bool
    {
        $now = now();
        $completedAt = $order->completed_at;

        return $customer->isCustomer()
            && (int) $order->customer_id === (int) $customer->id
            && $order->status === OrderStatus::Completed
            && $completedAt !== null
            && $completedAt->greaterThanOrEqualTo($now->copy()->subDays(7))
            && $completedAt->lessThanOrEqualTo($now);
    }

    /**
     * @param  list<UploadedFile>  $evidence
     */
    public function openByCustomer(
        Order $order,
        User $customer,
        string $category,
        string $description,
        array $evidence,
    ): Dispute {
        $storedPaths = [];

        try {
            $dispute = DB::transaction(function () use ($order, $customer, $category, $description, $evidence, &$storedPaths) {
                $order = Order::query()->lockForUpdate()->findOrFail($order->id);

                if (! $this->canCustomerOpen($order, $customer)) {
                    throw new BookingException(__('Only completed orders can be disputed within 7 days after completion.'));
                }

                if (count($evidence) > 5) {
                    throw new BookingException(__('A dispute may include no more than 5 evidence images.'));
                }

                AuditContext::set($customer, 'Customer submitted dispute');

                $dispute = Dispute::forceCreate([
                    'order_id' => $order->id,
                    'opened_by_admin_id' => null,
                    'opened_by_customer_id' => $customer->id,
                    'category' => $category,
                    'description' => $description,
                    'status' => DisputeStatus::Open,
                ]);

                foreach ($evidence as $file) {
                    $path = $file->store("disputes/{$dispute->id}", 'local');
                    if (! is_string($path) || $path === '') {
                        throw new RuntimeException('Unable to store dispute evidence.');
                    }

                    $storedPaths[] = $path;
                    $mimeType = $file->getMimeType();
                    if ($mimeType === null) {
                        throw new RuntimeException('Unable to determine dispute evidence type.');
                    }

                    $fileSize = $file->getSize();
                    if (! is_int($fileSize)) {
                        throw new RuntimeException('Unable to determine dispute evidence size.');
                    }

                    $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                    $evidenceRecord = new DisputeEvidence;
                    $evidenceRecord->forceFill([
                        'uploaded_by_user_id' => $customer->id,
                        'storage_path' => $path,
                        'original_name' => mb_substr($originalName, 0, 255),
                        'mime_type' => $mimeType,
                        'file_size_bytes' => $fileSize,
                    ]);

                    $dispute->evidence()->save($evidenceRecord);
                }

                return $dispute;
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $exception;
        }

        $this->notifier->disputeOpened($dispute);

        return $dispute;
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
