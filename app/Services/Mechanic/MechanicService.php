<?php

namespace App\Services\Mechanic;

use App\Enums\MechanicAssignmentStatus;
use App\Enums\WorkOrderStatus;
use App\Models\MechanicAssignment;
use App\Models\MechanicWorkLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AuditLogger;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MechanicService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantStorageService $storageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Menugaskan mekanik pada Work Order (level WO atau item spesifik).
     *
     * @param  array<string, mixed>  $data
     */
    public function assignMechanic(WorkOrder $workOrder, array $data): MechanicAssignment
    {
        return DB::transaction(function () use ($workOrder, $data): MechanicAssignment {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if (in_array($lockedWo->status, [WorkOrderStatus::Completed->value, WorkOrderStatus::Cancelled->value], true)) {
                throw ValidationException::withMessages([
                    'work_order' => ['Tidak dapat menugaskan mekanik pada Work Order yang sudah selesai atau dibatalkan.'],
                ]);
            }

            $mechanic = User::query()
                ->forCurrentTenant()
                ->where('status', 'active')
                ->findOrFail((int) $data['mechanic_id']);

            if (! $mechanic->hasPermissionTo('mechanic_tasks.execute') && ! $mechanic->hasRole('mechanic')) {
                throw ValidationException::withMessages([
                    'mechanic_id' => ['Pengguna yang dipilih bukan mekanik operasional.'],
                ]);
            }

            if (! $mechanic->canAccessBranch($lockedWo->branch_id)) {
                throw ValidationException::withMessages([
                    'mechanic_id' => ['Mekanik tersebut tidak ditugaskan pada cabang Work Order ini.'],
                ]);
            }

            $woItem = null;
            if (! empty($data['work_order_item_id'])) {
                $woItem = WorkOrderItem::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->where('work_status', '!=', 'cancelled')
                    ->findOrFail((int) $data['work_order_item_id']);
            }

            $existing = MechanicAssignment::withoutGlobalScopes()
                ->where('work_order_id', $lockedWo->id)
                ->where('mechanic_id', $mechanic->id)
                ->where('work_order_item_id', $woItem?->id)
                ->where('status', '!=', MechanicAssignmentStatus::Cancelled->value)
                ->first();

            if ($existing) {
                $existing->update([
                    'assignment_role' => $data['assignment_role'] ?? $existing->assignment_role,
                    'estimated_minutes' => isset($data['estimated_minutes']) ? (int) $data['estimated_minutes'] : $existing->estimated_minutes,
                    'notes' => array_key_exists('notes', $data) ? $data['notes'] : $existing->notes,
                ]);

                return $existing->fresh(['mechanic', 'workOrderItem']);
            }

            $actor = $this->tenantContext->user();

            $assignment = MechanicAssignment::query()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'work_order_item_id' => $woItem?->id,
                'mechanic_id' => $mechanic->id,
                'assigned_by' => $actor->id,
                'assignment_role' => $data['assignment_role'] ?? 'lead',
                'status' => MechanicAssignmentStatus::Assigned->value,
                'estimated_minutes' => isset($data['estimated_minutes']) ? (int) $data['estimated_minutes'] : null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($woItem) {
                $woItem->update([
                    'mechanic_id' => $mechanic->id,
                    'work_status' => $woItem->work_status === 'pending' ? 'assigned' : $woItem->work_status,
                ]);
            } else {
                WorkOrderItem::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->whereNull('mechanic_id')
                    ->where('work_status', 'pending')
                    ->update([
                        'mechanic_id' => $mechanic->id,
                        'work_status' => 'assigned',
                    ]);
            }

            $this->auditLogger->log(
                action: 'mechanic.assigned',
                module: 'mechanics',
                entity: $assignment,
                newValues: [
                    'wo_number' => $lockedWo->wo_number,
                    'mechanic_id' => $mechanic->id,
                    'mechanic_name' => $mechanic->name,
                    'assignment_role' => $assignment->assignment_role,
                    'work_order_item_id' => $woItem?->id,
                ],
                branchId: $lockedWo->branch_id,
            );

            return $assignment->load(['mechanic', 'workOrderItem']);
        });
    }

    /**
     * Mencatat aktivitas kerja mekanik (mulai, jeda, lanjut, selesai, catatan, foto, atau temuan tambahan)
     * dengan dukungan penuh idempotensi client_draft_uuid untuk antrean offline mobile.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordWorkLog(
        WorkOrder $workOrder,
        User $actor,
        array $data,
        ?UploadedFile $photo = null,
    ): MechanicWorkLog {
        return DB::transaction(function () use ($workOrder, $actor, $data, $photo): MechanicWorkLog {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);
            $draftUuid = ! empty($data['client_draft_uuid']) ? trim((string) $data['client_draft_uuid']) : null;

            if ($draftUuid !== null && $draftUuid !== '') {
                $existing = MechanicWorkLog::withoutGlobalScopes()
                    ->where('tenant_id', $lockedWo->tenant_id)
                    ->where('client_draft_uuid', $draftUuid)
                    ->first();

                if ($existing) {
                    if ((int) $existing->work_order_id !== (int) $lockedWo->id || (int) $existing->mechanic_id !== (int) $actor->id) {
                        throw ValidationException::withMessages([
                            'client_draft_uuid' => ['client_draft_uuid sudah pernah digunakan pada transaksi atau mekanik yang berbeda.'],
                        ]);
                    }

                    return $existing->load(['mechanic', 'assignment', 'workOrderItem']);
                }
            }

            $assignment = null;
            if (! empty($data['mechanic_assignment_id'])) {
                $assignment = MechanicAssignment::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $data['mechanic_assignment_id']);
            } else {
                $assignment = MechanicAssignment::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->where('mechanic_id', $actor->id)
                    ->where('status', '!=', MechanicAssignmentStatus::Cancelled->value)
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();
            }

            if ($actor->isPureMechanic()) {
                if (! $assignment || (int) $assignment->mechanic_id !== (int) $actor->id) {
                    throw new AuthorizationException('Anda hanya diizinkan mencatat pekerjaan pada Work Order yang ditugaskan kepada Anda.');
                }
            }

            $mechanicId = $assignment ? $assignment->mechanic_id : (int) ($data['mechanic_id'] ?? $actor->id);
            $logType = (string) $data['log_type'];

            $woItemId = $data['work_order_item_id'] ?? $assignment?->work_order_item_id;
            $woItem = $woItemId
                ? WorkOrderItem::withoutGlobalScopes()->where('work_order_id', $lockedWo->id)->lockForUpdate()->findOrFail((int) $woItemId)
                : null;

            // ATURAN WAJIB #1 & #2: Pekerjaan TIDAK BOLEH dimulai/diselesaikan sebelum estimasi disetujui & WO berstatus Dikerjakan!
            if (in_array($logType, ['start', 'resume', 'complete'], true)) {
                if (! $lockedWo->has_approved_estimate || $lockedWo->status !== WorkOrderStatus::InProgress->value) {
                    throw ValidationException::withMessages([
                        'work_order' => ['Pekerjaan mekanik tidak dapat dimulai atau diselesaikan sebelum estimasi disetujui dan status Work Order berada pada Dikerjakan.'],
                    ]);
                }

                if ($woItem && ! $woItem->is_approved) {
                    throw ValidationException::withMessages([
                        'work_order_item_id' => ['Item pekerjaan tambahan ini belum disetujui pelanggan sehingga tidak boleh dikerjakan terlebih dahulu.'],
                    ]);
                }
            }

            if (in_array($logType, ['additional_finding', 'part_request', 'progress_note'], true) && empty(trim((string) ($data['notes'] ?? '')))) {
                throw ValidationException::withMessages([
                    'notes' => ['Catatan penjelasan wajib diisi untuk progres, temuan tambahan, atau permintaan suku cadang.'],
                ]);
            }

            $storedPhotoId = null;
            if ($photo) {
                $storedFile = $this->storageService->storeUploadedFile($photo, 'mechanic_work_photo');
                $storedPhotoId = $storedFile->id;
            }

            $loggedAt = ! empty($data['logged_at']) ? now()->parse($data['logged_at']) : now();
            $durationMinutes = isset($data['duration_minutes']) ? max(0, (int) $data['duration_minutes']) : 0;

            if ($assignment) {
                if (in_array($logType, ['start', 'resume'], true)) {
                    $assignment->update([
                        'status' => MechanicAssignmentStatus::InProgress->value,
                        'started_at' => $assignment->started_at ?? $loggedAt,
                        'paused_at' => null,
                    ]);

                    if ($woItem && $woItem->is_approved) {
                        $woItem->update(['work_status' => 'in_progress']);
                    } else {
                        WorkOrderItem::withoutGlobalScopes()
                            ->where('work_order_id', $lockedWo->id)
                            ->where(function ($q) use ($assignment): void {
                                $q->where('mechanic_id', $assignment->mechanic_id);
                                if ($assignment->assignment_role === 'lead' && $assignment->work_order_item_id === null) {
                                    $q->orWhereNull('mechanic_id');
                                }
                            })
                            ->where('is_approved', true)
                            ->whereIn('work_status', ['pending', 'assigned'])
                            ->update([
                                'mechanic_id' => $assignment->mechanic_id,
                                'work_status' => 'in_progress',
                            ]);
                    }
                } elseif ($logType === 'pause') {
                    if ($durationMinutes === 0 && $assignment->started_at) {
                        $durationMinutes = max(1, (int) $assignment->started_at->diffInMinutes($loggedAt));
                    }
                    $assignment->update([
                        'status' => MechanicAssignmentStatus::Paused->value,
                        'paused_at' => $loggedAt,
                        'actual_minutes' => (int) $assignment->actual_minutes + $durationMinutes,
                    ]);
                } elseif ($logType === 'complete') {
                    if ($durationMinutes === 0 && $assignment->started_at && $assignment->status === MechanicAssignmentStatus::InProgress->value) {
                        $durationMinutes = max(1, (int) $assignment->started_at->diffInMinutes($loggedAt));
                    }
                    $assignment->update([
                        'status' => MechanicAssignmentStatus::Completed->value,
                        'completed_at' => $loggedAt,
                        'paused_at' => null,
                        'actual_minutes' => max(1, (int) $assignment->actual_minutes + $durationMinutes),
                    ]);

                    if ($woItem && $woItem->is_approved) {
                        $woItem->update(['work_status' => 'completed']);
                    } else {
                        WorkOrderItem::withoutGlobalScopes()
                            ->where('work_order_id', $lockedWo->id)
                            ->where(function ($q) use ($assignment): void {
                                $q->where('mechanic_id', $assignment->mechanic_id);
                                if ($assignment->assignment_role === 'lead' && $assignment->work_order_item_id === null) {
                                    $q->orWhereNull('mechanic_id');
                                }
                            })
                            ->where('is_approved', true)
                            ->whereIn('work_status', ['pending', 'assigned', 'in_progress'])
                            ->update([
                                'mechanic_id' => $assignment->mechanic_id,
                                'work_status' => 'completed',
                            ]);
                    }
                }
            }

            $followupStatus = in_array($logType, ['additional_finding', 'part_request'], true)
                ? 'pending_sa_review'
                : 'none';

            $workLog = MechanicWorkLog::query()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'mechanic_assignment_id' => $assignment?->id,
                'work_order_item_id' => $woItem?->id,
                'mechanic_id' => $mechanicId,
                'client_draft_uuid' => $draftUuid,
                'log_type' => $logType,
                'logged_at' => $loggedAt,
                'duration_minutes' => $durationMinutes,
                'notes' => $data['notes'] ?? null,
                'checklist_payload' => $data['checklist_payload'] ?? null,
                'requested_items_payload' => $data['requested_items_payload'] ?? null,
                'photo_tenant_file_id' => $storedPhotoId,
                'followup_status' => $followupStatus,
            ]);

            $this->auditLogger->log(
                action: 'mechanic.work_logged',
                module: 'mechanics',
                entity: $workLog,
                newValues: [
                    'wo_number' => $lockedWo->wo_number,
                    'log_type' => $logType,
                    'duration_minutes' => $durationMinutes,
                    'followup_status' => $followupStatus,
                    'client_draft_uuid' => $draftUuid,
                ],
                branchId: $lockedWo->branch_id,
            );

            return $workLog->load(['mechanic', 'assignment', 'workOrderItem']);
        });
    }
}
