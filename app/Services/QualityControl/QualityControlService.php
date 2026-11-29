<?php

namespace App\Services\QualityControl;

use App\Enums\WorkOrderStatus;
use App\Models\MechanicAssignment;
use App\Models\OdometerReading;
use App\Models\QualityControl;
use App\Models\QualityControlItem;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Models\WorkOrderStatusHistory;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\Notification\NotificationService;
use App\Services\TenantStorageService;
use App\Services\WorkOrder\WorkOrderStateMachine;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QualityControlService
{
    public const DEFAULT_QC_CHECKLIST = [
        'Kesesuaian hasil pengerjaan dengan item Work Order yang disetujui',
        'Pemeriksaan kebocoran fluida & kekencangan baut pengikat',
        'Pemeriksaan indikator panel instrumen & kelistrikan dasar',
        'Kebersihan ruang mesin, eksterior, dan kabin kendaraan',
        'Uji fungsi pengereman, kemudi, dan kelayakan jalan',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly WorkOrderStateMachine $stateMachine,
        private readonly NotificationService $notificationService,
        private readonly TenantStorageService $storageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Mengambil daftar item checklist QC yang berlaku saat ini berdasarkan jenis kendaraan pada Work Order.
     *
     * @return list<string>
     */
    public function resolveChecklistTemplateForWorkOrder(WorkOrder $workOrder): array
    {
        $vehicle = Vehicle::withoutGlobalScopes()->find($workOrder->vehicle_id);
        if ($vehicle && $vehicle->vehicle_type_id) {
            $tvt = TenantVehicleType::withoutGlobalScopes()
                ->where('tenant_id', $workOrder->tenant_id)
                ->where('vehicle_type_id', $vehicle->vehicle_type_id)
                ->first();

            if ($tvt && is_array($tvt->qc_checklist_config) && $tvt->qc_checklist_config !== []) {
                return array_values($tvt->qc_checklist_config);
            }
        }

        return self::DEFAULT_QC_CHECKLIST;
    }

    public function isQcRequiredForWorkOrder(WorkOrder $workOrder): bool
    {
        $vehicle = Vehicle::withoutGlobalScopes()->find($workOrder->vehicle_id);
        if ($vehicle && $vehicle->vehicle_type_id) {
            $tvt = TenantVehicleType::withoutGlobalScopes()
                ->where('tenant_id', $workOrder->tenant_id)
                ->where('vehicle_type_id', $vehicle->vehicle_type_id)
                ->first();
            if ($tvt !== null && $tvt->qc_required === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Mencatat pemeriksaan Quality Control (QC) pada Work Order tanpa mengubah estimasi yang telah disetujui.
     * - Menyimpan snapshot checklist historis, siklus attempt_number, dan lampiran foto pemeriksaan.
     * - Jika result = passed: set qc_passed = true dan (default) otomatis transisi ke Siap Diambil + kirim notifikasi.
     * - Jika result = failed_rework: set qc_passed = false, buka kembali tugas perbaikan untuk mekanik, kirim notifikasi rework, dan kembalikan WO ke Dikerjakan.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile|null>  $itemPhotos
     */
    public function recordInspection(
        WorkOrder $workOrder,
        array $data,
        ?UploadedFile $headerPhoto = null,
        array $itemPhotos = [],
    ): QualityControl {
        return DB::transaction(function () use ($workOrder, $data, $headerPhoto, $itemPhotos): QualityControl {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if ($lockedWo->status !== WorkOrderStatus::Qc->value) {
                throw ValidationException::withMessages([
                    'work_order' => ['Pemeriksaan Quality Control hanya dapat dilakukan ketika Work Order berada pada status Quality Control (QC).'],
                ]);
            }

            $templateSnapshot = $this->resolveChecklistTemplateForWorkOrder($lockedWo);
            $items = $data['items'] ?? [];
            if (! is_array($items) || $items === []) {
                throw ValidationException::withMessages([
                    'items' => ['Checklist pemeriksaan QC wajib memuat minimal satu item pemeriksaan.'],
                ]);
            }

            $result = (string) $data['result'];
            if (! in_array($result, ['passed', 'failed_rework'], true)) {
                throw ValidationException::withMessages([
                    'result' => ['Hasil QC harus berupa passed (Lulus QC) atau failed_rework (Gagal / Perlu Perbaikan Ulang).'],
                ]);
            }

            $hasFailedItem = collect($items)->contains(fn ($it) => ($it['status'] ?? '') === 'fail');
            if ($result === 'passed' && $hasFailedItem) {
                throw ValidationException::withMessages([
                    'result' => ['Work Order tidak dapat dinyatakan Lulus QC apabila masih terdapat item checklist berstatus Gagal (Fail).'],
                ]);
            }

            if ($result === 'failed_rework' && empty(trim((string) ($data['notes'] ?? '')))) {
                throw ValidationException::withMessages([
                    'notes' => ['Keputusan Rework (Gagal QC) wajib menyertakan catatan perbaikan ulang untuk mekanik.'],
                ]);
            }

            $odometerOut = isset($data['odometer_out']) && $data['odometer_out'] !== ''
                ? (int) $data['odometer_out']
                : null;

            if ($odometerOut !== null && $odometerOut < (int) $lockedWo->odometer) {
                throw ValidationException::withMessages([
                    'odometer_out' => ["Odometer keluar ({$odometerOut} km) tidak boleh lebih kecil dari odometer masuk ({$lockedWo->odometer} km)."],
                ]);
            }

            $actor = $this->tenantContext->user();
            $qcNumber = $this->sequenceService->nextNumber('QC', $lockedWo->branch_id);
            $attemptNumber = QualityControl::withoutGlobalScopes()
                ->where('work_order_id', $lockedWo->id)
                ->count() + 1;

            $headerPhotoFileId = null;
            if ($headerPhoto instanceof UploadedFile) {
                $storedHeaderPhoto = $this->storageService->storeUploadedFile($headerPhoto, 'qc_photos');
                $headerPhotoFileId = $storedHeaderPhoto->id;
            }

            $qc = QualityControl::withoutGlobalScopes()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'qc_number' => $qcNumber,
                'attempt_number' => $attemptNumber,
                'inspector_id' => $actor->id,
                'result' => $result,
                'road_test_done' => (bool) ($data['road_test_done'] ?? false),
                'odometer_out' => $odometerOut,
                'notes' => $data['notes'] ?? null,
                'checklist_template_snapshot' => $templateSnapshot,
                'photo_tenant_file_id' => $headerPhotoFileId,
                'inspected_at' => now(),
            ]);

            foreach (array_values($items) as $idx => $item) {
                $itemPhotoFileId = null;
                if (isset($itemPhotos[$idx]) && $itemPhotos[$idx] instanceof UploadedFile) {
                    $storedItemPhoto = $this->storageService->storeUploadedFile($itemPhotos[$idx], 'qc_photos');
                    $itemPhotoFileId = $storedItemPhoto->id;
                }

                QualityControlItem::withoutGlobalScopes()->create([
                    'tenant_id' => $lockedWo->tenant_id,
                    'quality_control_id' => $qc->id,
                    'item_name' => trim((string) $item['item_name']),
                    'status' => (string) ($item['status'] ?? 'pass'),
                    'notes' => $item['notes'] ?? null,
                    'photo_tenant_file_id' => $itemPhotoFileId,
                ]);
            }

            $woUpdates = ['qc_passed' => $result === 'passed'];
            if ($odometerOut !== null) {
                $woUpdates['odometer_out'] = $odometerOut;
            }
            $lockedWo->update($woUpdates);

            $this->auditLogger->log(
                action: $result === 'passed' ? 'qc.passed' : 'qc.failed_rework',
                module: 'quality_controls',
                entity: $qc,
                newValues: [
                    'qc_number' => $qc->qc_number,
                    'attempt_number' => $qc->attempt_number,
                    'work_order_id' => $lockedWo->id,
                    'wo_number' => $lockedWo->wo_number,
                    'result' => $result,
                    'road_test_done' => $qc->road_test_done,
                ],
                branchId: $lockedWo->branch_id,
            );

            if ($result === 'passed') {
                $autoReady = array_key_exists('auto_ready_for_pickup', $data) ? (bool) $data['auto_ready_for_pickup'] : true;
                if ($autoReady) {
                    $updatedWo = $this->stateMachine->transition(
                        $lockedWo->fresh(),
                        WorkOrderStatus::ReadyForPickup,
                        'Lulus pemeriksaan Quality Control #'.$qc->attempt_number.' ('.$qc->qc_number.').'.($qc->notes ? ' Catatan: '.$qc->notes : ''),
                        QualityControl::class,
                        $qc->id
                    );
                    $this->notificationService->notifyReadyForPickup($updatedWo);
                }
            } else {
                $reworkInstruction = trim((string) $data['notes']);

                // Kembalikan tugas perbaikan kepada mekanik yang bertugas pada WO ini & kirim notifikasi rework
                $activeAssignments = MechanicAssignment::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->where('status', '!=', 'cancelled')
                    ->lockForUpdate()
                    ->get();

                foreach ($activeAssignments as $asg) {
                    $asg->update([
                        'status' => 'assigned',
                        'completed_at' => null,
                        'rework_count' => (int) $asg->rework_count + 1,
                        'rework_notes' => "[QC #{$qc->attempt_number} {$qc->qc_number}] {$reworkInstruction}",
                        'last_rework_qc_id' => $qc->id,
                    ]);

                    $this->notificationService->createNotification([
                        'tenant_id' => $lockedWo->tenant_id,
                        'branch_id' => $lockedWo->branch_id,
                        'recipient_user_id' => $asg->mechanic_id,
                        'work_order_id' => $lockedWo->id,
                        'event_type' => 'qc_rework_assigned',
                        'channel' => 'in_app',
                        'title' => "Perbaikan Ulang (Rework QC) — {$lockedWo->wo_number}",
                        'message' => "Pemeriksaan QC #{$qc->attempt_number} ({$qc->qc_number}) mengembalikan WO {$lockedWo->wo_number} untuk diperbaiki ulang: {$reworkInstruction}",
                    ]);
                }

                $this->stateMachine->transition(
                    $lockedWo->fresh(),
                    WorkOrderStatus::InProgress,
                    'Dikembalikan ke pengerjaan (Rework QC #'.$qc->attempt_number.' '.$qc->qc_number.'): '.$reworkInstruction,
                    QualityControl::class,
                    $qc->id
                );
            }

            return $qc->load(['items.photoFile', 'photoFile', 'inspector', 'workOrder']);
        });
    }

    /**
     * Mencatat serah terima fisik kendaraan ke pelanggan/perwakilan & menyelesaikan Work Order.
     * Memastikan syarat wajib #14 & #15 terpenuhi: lulus QC, berstatus Siap Diambil, dan invoice lunas / kredit tempo disetujui Manager.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordHandover(WorkOrder $workOrder, array $data = []): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $data): WorkOrder {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if ($lockedWo->status !== WorkOrderStatus::ReadyForPickup->value) {
                throw ValidationException::withMessages([
                    'work_order' => ['Serah terima kendaraan hanya dapat dilakukan pada Work Order berstatus Siap Diambil.'],
                ]);
            }

            if ($this->isQcRequiredForWorkOrder($lockedWo) && ! $lockedWo->qc_passed) {
                throw ValidationException::withMessages([
                    'work_order' => ['Kendaraan belum dinyatakan Lulus Quality Control (QC).'],
                ]);
            }

            if (! $lockedWo->invoice_settled_or_credit_approved) {
                throw ValidationException::withMessages([
                    'invoice' => ['Kendaraan tidak dapat diserahkan sebelum Invoice lunas atau pembayaran tempo disetujui oleh Manager/Owner.'],
                ]);
            }

            $odometerOut = isset($data['odometer_out']) && $data['odometer_out'] !== ''
                ? (int) $data['odometer_out']
                : ($lockedWo->odometer_out ?? (int) $lockedWo->odometer);

            if ($odometerOut < (int) $lockedWo->odometer) {
                throw ValidationException::withMessages([
                    'odometer_out' => ["Odometer serah terima ({$odometerOut} km) tidak boleh lebih rendah dari odometer masuk ({$lockedWo->odometer} km)."],
                ]);
            }

            $actor = $this->tenantContext->user();
            $receiverName = trim((string) ($data['receiver_name'] ?? ''));

            $lockedWo->update([
                'odometer_out' => $odometerOut,
                'handover_at' => now(),
                'handed_over_by' => $actor->id,
            ]);

            // Sinkronkan odometer keluar terbaru pada master kendaraan & riwayat odometer
            $vehicle = Vehicle::withoutGlobalScopes()->lockForUpdate()->find($lockedWo->vehicle_id);
            if ($vehicle && $odometerOut > (int) $vehicle->current_odometer) {
                $previous = (int) $vehicle->current_odometer;
                $vehicle->update([
                    'previous_odometer' => $previous,
                    'current_odometer' => $odometerOut,
                ]);

                OdometerReading::withoutGlobalScopes()->create([
                    'tenant_id' => $lockedWo->tenant_id,
                    'branch_id' => $lockedWo->branch_id,
                    'vehicle_id' => $vehicle->id,
                    'work_order_id' => $lockedWo->id,
                    'odometer_value' => $odometerOut,
                    'previous_value' => $previous,
                    'source' => 'handover',
                    'is_anomaly' => false,
                    'recorded_by' => $actor->id,
                    'recorded_at' => now(),
                    'notes' => 'Pembacaan odometer saat serah terima kendaraan WO '.$lockedWo->wo_number,
                ]);
            }

            $handoverNote = 'Kendaraan diserahkan kepada '.($receiverName !== '' ? $receiverName : 'pelanggan')
                ." pada odometer {$odometerOut} km.".(! empty($data['notes']) ? ' Catatan: '.trim((string) $data['notes']) : '');

            $this->auditLogger->log(
                action: 'work_order.handover_recorded',
                module: 'work_orders',
                entity: $lockedWo,
                newValues: [
                    'wo_number' => $lockedWo->wo_number,
                    'odometer_out' => $odometerOut,
                    'receiver_name' => $receiverName ?: null,
                    'handover_at' => $lockedWo->handover_at?->toIso8601String(),
                ],
                branchId: $lockedWo->branch_id,
            );

            $completeNow = array_key_exists('complete_work_order', $data) ? (bool) $data['complete_work_order'] : true;
            if ($completeNow) {
                return $this->stateMachine->transition(
                    $lockedWo->fresh(),
                    WorkOrderStatus::Completed,
                    $handoverNote
                );
            }

            WorkOrderStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'previous_status' => $lockedWo->status,
                'new_status' => $lockedWo->status,
                'changed_by' => $actor->id,
                'changed_at' => now(),
                'notes' => $handoverNote,
            ]);

            return $lockedWo->fresh();
        });
    }
}
