<?php

namespace App\Services\Reminder;

use App\Models\Customer;
use App\Models\ServiceReminder;
use App\Models\Tenant;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\Notification\NotificationService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServiceReminderService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly NotificationService $notificationService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Dipanggil otomatis ketika Work Order selesai:
     * 1) Menyelesaikan pengingat servis terbuka sebelumnya untuk kendaraan yang sama agar tidak terus dikirim.
     * 2) Menjadwalkan pengingat servis berikutnya berdasarkan interval tanggal & odometer aktual (tanpa mengarang angka perkiraan jika odometer belum tersedia!).
     */
    public function scheduleFromCompletedWorkOrder(WorkOrder $workOrder): ?ServiceReminder
    {
        if (! Schema::hasTable('service_reminders')) {
            return null;
        }

        return DB::transaction(function () use ($workOrder): ?ServiceReminder {
            $vehicle = Vehicle::withoutGlobalScopes()->find($workOrder->vehicle_id);
            $customer = Customer::withoutGlobalScopes()->find($workOrder->customer_id);
            if (! $vehicle || ! $customer) {
                return null;
            }

            // Selesaikan pengingat lama yang masih aktif agar tidak dikirim lagi setelah pelanggan melakukan servis
            ServiceReminder::withoutGlobalScopes()
                ->where('tenant_id', $workOrder->tenant_id)
                ->where('vehicle_id', $vehicle->id)
                ->whereIn('status', [
                    ServiceReminder::STATUS_SCHEDULED,
                    ServiceReminder::STATUS_DUE,
                    ServiceReminder::STATUS_SENT,
                ])
                ->where(fn ($q) => $q->whereNull('source_work_order_id')->orWhere('source_work_order_id', '!=', $workOrder->id))
                ->update([
                    'status' => ServiceReminder::STATUS_COMPLETED,
                    'completed_work_order_id' => $workOrder->id,
                    'completed_at' => now(),
                ]);

            $idemKey = 'SRM-WO-'.$workOrder->uuid;
            $existing = ServiceReminder::withoutGlobalScopes()
                ->where('tenant_id', $workOrder->tenant_id)
                ->where('idempotency_key', $idemKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $intervalMonths = 6;
            $intervalKm = 10000;
            if ($vehicle->vehicle_type_id) {
                $tvt = TenantVehicleType::withoutGlobalScopes()
                    ->where('tenant_id', $workOrder->tenant_id)
                    ->where('vehicle_type_id', $vehicle->vehicle_type_id)
                    ->first();
                if ($tvt) {
                    $intervalMonths = max(1, (int) ($tvt->service_interval_months ?: 6));
                    $intervalKm = max(500, (int) ($tvt->service_interval_km ?: 10000));
                }
            }

            // ATURAN WAJIB SECTION 4 #8: Jika odometer aktual belum tersedia (0/null), JANGAN membuat angka perkiraan palsu!
            $actualOdometer = max(
                (int) ($workOrder->odometer_out ?? 0),
                (int) ($workOrder->odometer ?? 0),
                (int) ($vehicle->current_odometer ?? 0)
            );

            $baseOdometer = $actualOdometer > 0 ? $actualOdometer : null;
            $targetOdometer = $baseOdometer !== null ? ($baseOdometer + $intervalKm) : null;

            $baseDate = $workOrder->completed_at ? Carbon::parse($workOrder->completed_at) : now();
            $scheduledDate = $baseDate->copy()->addMonths($intervalMonths)->toDateString();

            $hadTenant = $this->tenantContext->hasTenant();
            if (! $hadTenant) {
                $t = Tenant::withoutGlobalScopes()->find($workOrder->tenant_id);
                if ($t) {
                    $this->tenantContext->setTenant($t);
                }
            }

            try {
                $reminderNumber = $this->sequenceService->nextNumber('SRM', $workOrder->branch_id);
            } finally {
                if (! $hadTenant) {
                    $this->tenantContext->clear();
                }
            }

            $reminder = ServiceReminder::withoutGlobalScopes()->create([
                'tenant_id' => $workOrder->tenant_id,
                'branch_id' => $workOrder->branch_id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'source_work_order_id' => $workOrder->id,
                'reminder_number' => $reminderNumber,
                'idempotency_key' => $idemKey,
                'scheduled_date' => $scheduledDate,
                'base_odometer' => $baseOdometer,
                'target_odometer' => $targetOdometer,
                'interval_months_snapshot' => $intervalMonths,
                'interval_km_snapshot' => $baseOdometer !== null ? $intervalKm : null,
                'status' => ServiceReminder::STATUS_SCHEDULED,
                'preferred_channel' => $customer->preferred_notification_channel ?: 'whatsapp',
                'notes' => "Jadwal pengingat otomatis pasca penyelesaian Work Order {$workOrder->wo_number}.",
            ]);

            if ($this->tenantContext->hasTenant()) {
                $this->auditLogger->log(
                    action: 'service_reminder.scheduled',
                    module: 'service_reminders',
                    entity: $reminder,
                    newValues: [
                        'reminder_number' => $reminder->reminder_number,
                        'scheduled_date' => $scheduledDate,
                        'target_odometer' => $targetOdometer,
                    ],
                    branchId: $workOrder->branch_id,
                );
            }

            return $reminder;
        });
    }

    /**
     * Pembuatan pengingat servis manual pada kendaraan.
     *
     * @param  array<string, mixed>  $data
     */
    public function createManualReminder(Vehicle $vehicle, array $data): ServiceReminder
    {
        return DB::transaction(function () use ($vehicle, $data): ServiceReminder {
            $customer = Customer::withoutGlobalScopes()->findOrFail($vehicle->customer_id);
            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : $this->tenantContext->branchId();
            $idemKey = ! empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : ('SRM-MAN-'.Str::uuid7());

            $existing = ServiceReminder::withoutGlobalScopes()
                ->where('tenant_id', $vehicle->tenant_id)
                ->where('idempotency_key', $idemKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $baseOdo = (int) ($vehicle->current_odometer ?? 0) > 0 ? (int) $vehicle->current_odometer : null;
            $targetOdo = isset($data['target_odometer']) && (int) $data['target_odometer'] > 0
                ? (int) $data['target_odometer']
                : null;

            $reminder = ServiceReminder::query()->create([
                'tenant_id' => $vehicle->tenant_id,
                'branch_id' => $branchId,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'reminder_number' => $this->sequenceService->nextNumber('SRM', $branchId),
                'idempotency_key' => $idemKey,
                'scheduled_date' => $data['scheduled_date'],
                'base_odometer' => $baseOdo,
                'target_odometer' => $targetOdo,
                'interval_months_snapshot' => (int) ($data['interval_months'] ?? 6),
                'interval_km_snapshot' => $targetOdo && $baseOdo ? max(0, $targetOdo - $baseOdo) : null,
                'status' => ServiceReminder::STATUS_SCHEDULED,
                'preferred_channel' => $data['preferred_channel'] ?? ($customer->preferred_notification_channel ?: 'whatsapp'),
                'notes' => $data['notes'] ?? null,
            ]);

            $this->auditLogger->log(
                action: 'service_reminder.created_manual',
                module: 'service_reminders',
                entity: $reminder,
                newValues: ['reminder_number' => $reminder->reminder_number, 'scheduled_date' => $reminder->scheduled_date?->toDateString()],
                branchId: $branchId,
            );

            return $reminder;
        });
    }

    public function cancelReminder(ServiceReminder $reminder, string $reason): ServiceReminder
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['Pembatalan pengingat servis wajib menyertakan alasan.'],
            ]);
        }

        if ($reminder->status === ServiceReminder::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'status' => ['Pengingat servis yang sudah selesai tidak dapat dibatalkan.'],
            ]);
        }

        $reminder->update([
            'status' => ServiceReminder::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => trim($reason),
        ]);

        if ($this->tenantContext->hasTenant()) {
            $this->auditLogger->log(
                action: 'service_reminder.cancelled',
                module: 'service_reminders',
                entity: $reminder,
                newValues: ['status' => 'cancelled', 'reason' => trim($reason)],
                branchId: $reminder->branch_id,
            );
        }

        return $reminder->fresh();
    }

    public function completeReminder(ServiceReminder $reminder, ?int $workOrderId = null): ServiceReminder
    {
        $reminder->update([
            'status' => ServiceReminder::STATUS_COMPLETED,
            'completed_work_order_id' => $workOrderId ?? $reminder->completed_work_order_id,
            'completed_at' => now(),
        ]);

        return $reminder->fresh();
    }

    /**
     * Memeriksa pengingat yang jatuh tempo berdasarkan tanggal atau odometer aktual terdaftar,
     * menghormati persetujuan komunikasi pelanggan, dan mencegah pengiriman berulang!
     *
     * @return array{checked: int, marked_due: int, sent: int, skipped_consent: int, failed: int}
     */
    public function processDueReminders(?int $tenantId = null): array
    {
        $today = now()->toDateString();

        $candidates = ServiceReminder::withoutGlobalScopes()
            ->with(['customer', 'vehicle', 'branch', 'tenant'])
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereIn('status', [ServiceReminder::STATUS_SCHEDULED, ServiceReminder::STATUS_DUE])
            ->orderBy('id')
            ->get();

        $stats = [
            'checked' => $candidates->count(),
            'marked_due' => 0,
            'sent' => 0,
            'skipped_consent' => 0,
            'failed' => 0,
        ];

        foreach ($candidates as $candidate) {
            DB::transaction(function () use ($candidate, $today, &$stats): void {
                $locked = ServiceReminder::withoutGlobalScopes()->lockForUpdate()->find($candidate->id);
                if (! $locked || ! in_array($locked->status, [ServiceReminder::STATUS_SCHEDULED, ServiceReminder::STATUS_DUE], true)) {
                    return;
                }

                // Cegah pengiriman ganda apabila sudah pernah terkirim
                if ($locked->sent_at !== null || $locked->notification_id !== null) {
                    $locked->update(['status' => ServiceReminder::STATUS_SENT]);

                    return;
                }

                $vehicle = Vehicle::withoutGlobalScopes()->find($locked->vehicle_id);
                $customer = Customer::withoutGlobalScopes()->find($locked->customer_id);
                $tenant = Tenant::withoutGlobalScopes()->find($locked->tenant_id);

                $isDateDue = $locked->scheduled_date !== null && $locked->scheduled_date->toDateString() <= $today;
                $isOdoDue = $locked->target_odometer !== null
                    && $vehicle !== null
                    && (int) $vehicle->current_odometer > 0
                    && (int) $vehicle->current_odometer >= (int) $locked->target_odometer;

                if (! $isDateDue && ! $isOdoDue && $locked->status !== ServiceReminder::STATUS_DUE) {
                    return;
                }

                if ($locked->status === ServiceReminder::STATUS_SCHEDULED) {
                    $locked->update([
                        'status' => ServiceReminder::STATUS_DUE,
                        'due_at' => $locked->due_at ?? now(),
                    ]);
                    $stats['marked_due']++;
                }

                if (! $customer || ! $vehicle) {
                    $locked->update([
                        'status' => ServiceReminder::STATUS_FAILED,
                        'failure_reason' => 'Data pelanggan atau kendaraan tidak ditemukan.',
                    ]);
                    $stats['failed']++;

                    return;
                }

                // Hormati persetujuan komunikasi pelanggan (opt-in / opt-out)
                if ($customer->communication_opt_in === false || $customer->communication_opted_out_at !== null) {
                    $locked->update([
                        'status' => ServiceReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancel_reason' => 'Dibatalkan otomatis karena pelanggan memilih berhenti menerima komunikasi pengingat (opt-out).',
                    ]);
                    $stats['skipped_consent']++;

                    return;
                }

                $contact = $locked->preferred_channel === 'email'
                    ? ($customer->email ?: $customer->phone)
                    : ($customer->phone ?: $customer->email);

                if (empty(trim((string) $contact))) {
                    $locked->update([
                        'status' => ServiceReminder::STATUS_FAILED,
                        'failure_reason' => 'Nomor telepon atau email pelanggan belum tersedia.',
                    ]);
                    $stats['failed']++;

                    return;
                }

                $odoNote = $locked->target_odometer !== null
                    ? ' atau saat odometer mencapai '.number_format((int) $locked->target_odometer, 0, ',', '.').' km'
                    : '';

                $msg = "Halo {$customer->name}, pengingat servis berkala untuk kendaraan *{$vehicle->plate_number}* ({$vehicle->brand} {$vehicle->model}) di *".($tenant?->name ?? 'Bengkel Kami')."* telah jatuh tempo pada *{$locked->scheduled_date?->format('d/m/Y')}*{$odoNote}. Silakan lakukan booking jadwal servis agar performa kendaraan tetap prima.";

                $notif = $this->notificationService->createNotification([
                    'tenant_id' => $locked->tenant_id,
                    'branch_id' => $locked->branch_id,
                    'customer_id' => $customer->id,
                    'event_type' => 'service_reminder_due',
                    'channel' => $locked->preferred_channel === 'email' ? 'email' : 'whatsapp_manual',
                    'title' => "Pengingat Servis Berkala — {$vehicle->plate_number}",
                    'message' => $msg,
                    'recipient_name' => $customer->name,
                    'recipient_contact' => $contact,
                ]);

                $locked->update([
                    'status' => ServiceReminder::STATUS_SENT,
                    'notification_id' => $notif->id,
                    'sent_at' => now(),
                    'failure_reason' => null,
                ]);
                $stats['sent']++;
            });
        }

        return $stats;
    }
}
