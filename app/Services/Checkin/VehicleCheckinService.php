<?php

namespace App\Services\Checkin;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Branch;
use App\Models\CheckinInspection;
use App\Models\CheckinInspectionItem;
use App\Models\CheckinPhoto;
use App\Models\Customer;
use App\Models\OdometerReading;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Models\VehicleCheckin;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\TenantStorageService;
use App\Services\WorkOrder\WorkOrderService;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class VehicleCheckinService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly TenantStorageService $storageService,
        private readonly VehicleIntegrationService $vehicleIntegrationService,
        private readonly WorkOrderService $workOrderService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Proses penerimaan fisik kendaraan (Check-in), penyimpanan snapshot checklist dari
     * jenis kendaraan, unggah foto multi-sudut, pencatatan odometer, dan pembuatan Work Order.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $photosByAngle
     * @return array{checkin: VehicleCheckin, work_order: WorkOrder}
     */
    public function processCheckin(array $data, array $photosByAngle = []): array
    {
        return DB::transaction(function () use ($data, $photosByAngle): array {
            $tenant = $this->tenantContext->tenant();
            $actor = $this->tenantContext->user();

            $lockedBooking = null;
            if (! empty($data['booking_id'])) {
                $lockedBooking = Booking::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $data['booking_id']);

                if ($lockedBooking->checkin()->exists() || $lockedBooking->workOrder()->exists()) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking ini sudah melalui proses Check-in dan memiliki Work Order aktif.'],
                    ]);
                }

                if (in_array($lockedBooking->status, [BookingStatus::Cancelled->value, BookingStatus::Expired->value], true)) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking yang sudah dibatalkan atau kedaluwarsa tidak dapat di-check-in.'],
                    ]);
                }

                if ($lockedBooking->dp_mode_snapshot === 'mandatory' && (float) $lockedBooking->dp_paid_amount < (float) $lockedBooking->dp_required_amount) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking ini memerlukan pelunasan/verifikasi DP wajib sebelum dapat di-check-in.'],
                    ]);
                }
            }

            $branchId = (int) ($lockedBooking?->branch_id ?? $data['branch_id'] ?? $this->tenantContext->branchId());
            $branch = Branch::withoutTenantScope()
                ->where('tenant_id', $tenant->id)
                ->findOrFail($branchId);

            if (! $actor->isOwner() && ! $actor->canAccessBranch($branch)) {
                abort(403, 'Anda tidak memiliki izin check-in pada cabang tersebut.');
            }

            $customerId = (int) ($lockedBooking?->customer_id ?? $data['customer_id']);
            $vehicleId = (int) ($lockedBooking?->vehicle_id ?? $data['vehicle_id']);

            $customer = Customer::query()->findOrFail($customerId);
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicleId);

            if ((int) $vehicle->customer_id !== (int) $customer->id) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['Kendaraan yang di-check-in tidak terdaftar atas nama pelanggan tersebut.'],
                ]);
            }

            $odometerValue = (int) $data['odometer_value'];
            $previousOdometer = (int) $vehicle->current_odometer;
            $odometerAnomaly = $odometerValue < $previousOdometer;

            $checkin = VehicleCheckin::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'checkin_number' => $this->sequenceService->nextNumber('CI', $branch->id),
                'booking_id' => $lockedBooking?->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'checked_in_by' => $actor->id,
                'checked_in_at' => now(),
                'odometer_value' => $odometerValue,
                'odometer_unit' => $data['odometer_unit'] ?? 'km',
                'fuel_level' => $data['fuel_level'] ?? null,
                'customer_complaint' => trim((string) ($data['customer_complaint'] ?? $lockedBooking?->complaint ?? '')),
                'vehicle_condition' => $data['vehicle_condition'] ?? null,
                'advisor_notes' => $data['advisor_notes'] ?? null,
            ]);

            // Snapshot Checklist Inspeksi dari konfigurasi jenis kendaraan saat ini
            $typeConfig = TenantVehicleType::query()
                ->where('vehicle_type_id', $vehicle->vehicle_type_id)
                ->first();

            $templateItems = $typeConfig?->checklist_config ?? [
                'Kondisi Body',
                'Kaca & Spion',
                'Lampu & Kelistrikan',
                'Kondisi Ban',
                'Interior & Kelengkapan Kendaraan',
            ];

            $inspection = CheckinInspection::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'vehicle_checkin_id' => $checkin->id,
                'vehicle_type_id' => $vehicle->vehicle_type_id,
                'checklist_template_snapshot' => $templateItems,
                'inspector_id' => $actor->id,
                'inspected_at' => now(),
                'notes' => $data['inspection_notes'] ?? null,
            ]);

            $submittedItems = $data['checklist_items'] ?? [];
            if ($submittedItems !== [] && is_array($submittedItems)) {
                foreach (array_values($submittedItems) as $idx => $itemInput) {
                    CheckinInspectionItem::query()->create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $branch->id,
                        'checkin_inspection_id' => $inspection->id,
                        'item_name' => (string) ($itemInput['item_name'] ?? ($templateItems[$idx] ?? 'Item #'.($idx + 1))),
                        'result_status' => (string) ($itemInput['result_status'] ?? 'good'),
                        'notes' => $itemInput['notes'] ?? null,
                        'sort_order' => $idx + 1,
                    ]);
                }
            } else {
                foreach (array_values($templateItems) as $idx => $label) {
                    CheckinInspectionItem::query()->create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $branch->id,
                        'checkin_inspection_id' => $inspection->id,
                        'item_name' => (string) $label,
                        'result_status' => 'good',
                        'notes' => null,
                        'sort_order' => $idx + 1,
                    ]);
                }
            }

            // Simpan foto multi-sudut ke private storage tenant
            foreach ($photosByAngle as $angle => $uploadedFile) {
                if (! ($uploadedFile instanceof UploadedFile)) {
                    continue;
                }
                $stored = $this->storageService->storeUploadedFile($uploadedFile, 'checkin_photos');
                CheckinPhoto::query()->create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'vehicle_checkin_id' => $checkin->id,
                    'photo_type' => (string) $angle,
                    'tenant_file_id' => $stored->id,
                    'caption' => $data['photo_captions'][$angle] ?? null,
                    'uploaded_by' => $actor->id,
                ]);
            }

            // Pencatatan Odometer & Verifikasi Anomali
            $vehicleUpdates = [
                'current_odometer' => $odometerValue,
            ];
            if ($odometerAnomaly) {
                $vehicleUpdates['previous_odometer'] = $previousOdometer;
                $vehicleUpdates['odometer_needs_verification'] = true;
                $vehicleUpdates['odometer_verification_note'] = "Odometer check-in ({$odometerValue} km) lebih kecil dari catatan sebelumnya ({$previousOdometer} km).";
            }
            $vehicle->update($vehicleUpdates);

            $syncStatus = 'not_applicable';
            $integrationEventId = null;

            if ($tenant->vehicle_integration_enabled && $vehicle->external_vehicle_id) {
                try {
                    $event = $this->vehicleIntegrationService->requestOdometerUpdate($vehicle, $odometerValue);
                    $syncStatus = $event->status === 'succeeded' ? 'synced' : 'pending';
                    $integrationEventId = $event->id;
                } catch (Throwable) {
                    $syncStatus = 'pending';
                }
            } elseif ($tenant->vehicle_integration_enabled) {
                $syncStatus = 'pending';
            }

            OdometerReading::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'vehicle_id' => $vehicle->id,
                'vehicle_checkin_id' => $checkin->id,
                'odometer_value' => $odometerValue,
                'previous_value' => $previousOdometer,
                'unit' => $checkin->odometer_unit,
                'source' => 'checkin',
                'recorded_at' => now(),
                'recorded_by' => $actor->id,
                'verification_status' => $odometerAnomaly ? 'needs_verification' : 'verified',
                'notes' => $odometerAnomaly ? $vehicleUpdates['odometer_verification_note'] : null,
                'sync_status' => $syncStatus,
                'integration_event_id' => $integrationEventId,
            ]);

            if ($lockedBooking) {
                $oldStatus = $lockedBooking->status;
                $lockedBooking->update([
                    'status' => BookingStatus::CheckedIn->value,
                    'checked_in_at' => now(),
                ]);

                BookingStatusHistory::withoutGlobalScopes()->create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'booking_id' => $lockedBooking->id,
                    'from_status' => $oldStatus,
                    'to_status' => BookingStatus::CheckedIn->value,
                    'changed_by' => $actor->id,
                    'notes' => "Kendaraan check-in ({$checkin->checkin_number}).",
                    'created_at' => now(),
                ]);
            }

            $workOrder = $this->workOrderService->createWorkOrder([
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'odometer' => $odometerValue,
                'complaint' => $checkin->customer_complaint,
                'advisor_notes' => $checkin->advisor_notes,
                'target_completion_at' => $data['target_completion_at'] ?? null,
            ], $checkin, $lockedBooking);

            $this->auditLogger->log(
                action: 'vehicle.checked_in',
                module: 'checkins',
                entity: $checkin,
                newValues: [
                    'checkin_number' => $checkin->checkin_number,
                    'wo_number' => $workOrder->wo_number,
                    'odometer_value' => $odometerValue,
                    'odometer_anomaly' => $odometerAnomaly,
                ],
                branchId: $branch->id,
            );

            return [
                'checkin' => $checkin->load(['inspection.items', 'photos', 'odometerReading']),
                'work_order' => $workOrder,
            ];
        });
    }
}
