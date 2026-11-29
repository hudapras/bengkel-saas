<?php

namespace App\Services\WorkOrder;

use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use App\Models\WorkOrderStatusHistory;
use App\Services\AuditLogger;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkOrderStateMachine
{
    /**
     * Peta transisi status resmi Work Order (9 status PRD).
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_TRANSITIONS = [
        WorkOrderStatus::Booking->value => [
            WorkOrderStatus::CheckedIn->value,
            WorkOrderStatus::Cancelled->value,
        ],
        WorkOrderStatus::CheckedIn->value => [
            WorkOrderStatus::WaitingApproval->value,
            WorkOrderStatus::Cancelled->value,
        ],
        WorkOrderStatus::WaitingApproval->value => [
            WorkOrderStatus::InProgress->value,
            WorkOrderStatus::WaitingParts->value,
            WorkOrderStatus::Cancelled->value,
        ],
        WorkOrderStatus::InProgress->value => [
            WorkOrderStatus::WaitingApproval->value,
            WorkOrderStatus::WaitingParts->value,
            WorkOrderStatus::Qc->value,
            WorkOrderStatus::Cancelled->value,
        ],
        WorkOrderStatus::WaitingParts->value => [
            WorkOrderStatus::InProgress->value,
            WorkOrderStatus::WaitingApproval->value,
            WorkOrderStatus::Cancelled->value,
        ],
        WorkOrderStatus::Qc->value => [
            WorkOrderStatus::ReadyForPickup->value,
            WorkOrderStatus::InProgress->value, // Rework jika gagal QC
        ],
        WorkOrderStatus::ReadyForPickup->value => [
            WorkOrderStatus::Completed->value,
        ],
        WorkOrderStatus::Completed->value => [],
        WorkOrderStatus::Cancelled->value => [],
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly InventoryService $inventoryService,
        private readonly VehicleIntegrationService $vehicleIntegrationService,
    ) {}

    /**
     * @return list<WorkOrderStatus>
     */
    public function allowedNextStatuses(WorkOrder $workOrder): array
    {
        $nextCodes = self::ALLOWED_TRANSITIONS[$workOrder->status] ?? [];

        return array_values(array_filter(array_map(
            fn (string $code) => WorkOrderStatus::tryFrom($code),
            $nextCodes
        )));
    }

    public function transition(
        WorkOrder $workOrder,
        WorkOrderStatus|string $targetStatus,
        ?string $notes = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): WorkOrder {
        $target = $targetStatus instanceof WorkOrderStatus
            ? $targetStatus
            : WorkOrderStatus::from($targetStatus);

        return DB::transaction(function () use ($workOrder, $target, $notes, $referenceType, $referenceId): WorkOrder {
            $locked = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);
            $current = $locked->status;

            $allowed = self::ALLOWED_TRANSITIONS[$current] ?? [];
            if (! in_array($target->value, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => ["Transisi status Work Order dari '{$locked->statusEnum()->label()}' ke '{$target->label()}' tidak diizinkan oleh aturan operasional."],
                ]);
            }

            // ATURAN WAJIB #1: WO TIDAK BOLEH masuk Dikerjakan (atau Menunggu Suku Cadang pasca estimasi) tanpa persetujuan estimasi!
            if (in_array($target, [WorkOrderStatus::InProgress, WorkOrderStatus::WaitingParts], true) && ! $locked->has_approved_estimate) {
                throw ValidationException::withMessages([
                    'status' => ['Work Order tidak dapat masuk status Dikerjakan sebelum estimasi disetujui pelanggan/penanggung jawab.'],
                ]);
            }

            // MODULE 9 & PHASE 4A GATE: Dilarang masuk Siap Diambil sebelum QC lulus jika QC diwajibkan pada jenis kendaraan!
            if ($target === WorkOrderStatus::ReadyForPickup && ! $locked->qc_passed) {
                $qcRequired = true;
                $veh = \App\Models\Vehicle::withoutGlobalScopes()->find($locked->vehicle_id);
                if ($veh && $veh->vehicle_type_id) {
                    $tvt = \App\Models\TenantVehicleType::withoutGlobalScopes()
                        ->where('tenant_id', $locked->tenant_id)
                        ->where('vehicle_type_id', $veh->vehicle_type_id)
                        ->first();
                    if ($tvt !== null && $tvt->qc_required === false) {
                        $qcRequired = false;
                    }
                }
                if ($qcRequired) {
                    throw ValidationException::withMessages([
                        'status' => ['Kendaraan tidak dapat masuk status Siap Diambil sebelum dinyatakan Lulus Quality Control (QC).'],
                    ]);
                }
            }

            // ATURAN WAJIB #14 & #15: WO Selesai hanya setelah serah terima & invoice lunas / tempo disetujui Manager!
            if ($target === WorkOrderStatus::Completed) {
                if (! $locked->handover_at) {
                    throw ValidationException::withMessages([
                        'status' => ['Work Order hanya dapat diselesaikan setelah serah terima kendaraan dicatat.'],
                    ]);
                }
                if (! $locked->invoice_settled_or_credit_approved) {
                    throw ValidationException::withMessages([
                        'status' => ['Work Order hanya dapat diselesaikan apabila invoice telah lunas atau pembayaran tempo telah disetujui Manager.'],
                    ]);
                }
            }

            if ($target === WorkOrderStatus::Cancelled && ($notes === null || trim($notes) === '')) {
                throw ValidationException::withMessages([
                    'notes' => ['Pembatalan Work Order wajib menyertakan alasan pembatalan.'],
                ]);
            }

            $actor = $this->tenantContext->user();
            $updates = ['status' => $target->value];

            if ($target === WorkOrderStatus::Completed) {
                $updates['completed_at'] = now();
            } elseif ($target === WorkOrderStatus::Cancelled) {
                $updates['cancelled_at'] = now();
                $updates['cancelled_by'] = $actor?->id;
                $updates['cancellation_reason'] = $notes;
            }

            $locked->update($updates);

            if ($target === WorkOrderStatus::Cancelled) {
                // ATURAN WAJIB #5: Lepas seluruh reservasi stok aktif apabila Work Order dibatalkan!
                $this->inventoryService->releaseAllWorkOrderReservations(
                    $locked,
                    "Pelepasan reservasi otomatis karena Work Order {$locked->wo_number} dibatalkan."
                );
            } elseif ($target === WorkOrderStatus::Completed) {
                // PHASE 2G: Tulis & kirim riwayat servis ke Outbox Aplikasi Kendaraan secara non-blocking
                $freshWo = $locked->fresh();
                $this->vehicleIntegrationService->enqueueAndDispatchServiceHistory($freshWo);
                // PHASE 4B: Selesaikan pengingat lama & jadwalkan pengingat servis berikutnya
                app(\App\Services\Reminder\ServiceReminderService::class)->scheduleFromCompletedWorkOrder($freshWo);
                // PHASE 4D: Sinkronisasi penyelesaian klaim rework garansi atau penerbitan garansi otomatis jika dikonfigurasi
                $warrantySvc = app(\App\Services\Warranty\ServiceWarrantyService::class);
                $warrantySvc->syncClaimResolutionFromWorkOrder($freshWo);
                $warrantySvc->autoIssueIfConfigured($freshWo);
            }

            WorkOrderStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'branch_id' => $locked->branch_id,
                'work_order_id' => $locked->id,
                'previous_status' => $current,
                'new_status' => $target->value,
                'changed_by' => $actor?->id,
                'changed_at' => now(),
                'notes' => $notes,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ]);

            $this->auditLogger->log(
                action: 'work_order.status_changed',
                module: 'work_orders',
                entity: $locked,
                oldValues: ['status' => $current],
                newValues: ['status' => $target->value, 'notes' => $notes],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }
}
