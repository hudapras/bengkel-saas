<?php

namespace App\Services\Booking;

use App\Enums\BookingPaymentStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingServiceItem;
use App\Models\BookingSlot;
use App\Models\BookingStatusHistory;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleService as CatalogServiceModel;
use App\Services\AuditLogger;
use App\Services\CustomerService;
use App\Services\DocumentSequenceService;
use App\Services\VehicleService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    private const DEFAULT_SLOT_HOURS = [
        '08:00:00', '09:00:00', '10:00:00', '11:00:00',
        '13:00:00', '14:00:00', '15:00:00', '16:00:00',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly BookingDpService $dpService,
        private readonly CustomerService $customerService,
        private readonly VehicleService $vehicleService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Daftar ketersediaan jam slot pada cabang dan tanggal tertentu.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getSlotsForBranchDate(Branch $branch, string $date): Collection
    {
        $existing = BookingSlot::withoutGlobalScopes()
            ->where('tenant_id', $branch->tenant_id)
            ->where('branch_id', $branch->id)
            ->whereDate('slot_date', $date)
            ->get()
            ->keyBy(fn (BookingSlot $s) => substr((string) $s->slot_time, 0, 8));

        return collect(self::DEFAULT_SLOT_HOURS)->map(function (string $time) use ($existing, $branch, $date): array {
            /** @var BookingSlot|null $slot */
            $slot = $existing->get($time);
            $capacity = $slot ? $slot->capacity : $branch->slot_capacity_per_hour;
            $booked = $slot ? $slot->booked_count : 0;
            $blocked = $slot ? $slot->is_blocked : false;

            return [
                'date' => $date,
                'time' => substr($time, 0, 5),
                'capacity' => $capacity,
                'booked_count' => $booked,
                'available_count' => $blocked ? 0 : max(0, $capacity - $booked),
                'is_available' => ! $blocked && ($capacity - $booked) > 0,
            ];
        });
    }

    /**
     * Membuat booking baru (termasuk dukungan Walk-in tanpa kendaraan/pelanggan terdaftar sebelumnya).
     *
     * @param  array<string, mixed>  $data
     */
    public function createBooking(array $data): Booking
    {
        return DB::transaction(function () use ($data): Booking {
            $actor = $this->tenantContext->user();
            $tenant = $this->tenantContext->tenant();

            $branchId = (int) ($data['branch_id'] ?? $this->tenantContext->branchId());
            $branch = Branch::withoutTenantScope()
                ->where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->find($branchId);

            if (! $branch) {
                throw ValidationException::withMessages([
                    'branch_id' => ['Cabang tujuan booking tidak valid atau sedang tidak aktif.'],
                ]);
            }

            if ($actor && ! $actor->isOwner() && ! $actor->isCustomer() && ! $actor->isFleetManager()) {
                if (! $actor->canAccessBranch($branch)) {
                    abort(403, 'Anda tidak memiliki hak akses untuk membuat booking pada cabang tersebut.');
                }
            }

            $isWalkIn = (bool) ($data['is_walk_in'] ?? false);
            $bookingSource = $isWalkIn
                ? 'walk_in'
                : (($actor?->isCustomer() || $actor?->isFleetManager()) ? 'customer_portal' : 'service_advisor');

            // Resolusi Customer & Vehicle (mendukung registrasi cepat saat walk-in!)
            [$customer, $vehicle] = $this->resolveCustomerAndVehicle($data, $isWalkIn);

            $normalizedTime = $this->normalizeSlotTime((string) $data['booking_time']);
            $bookingDate = (string) $data['booking_date'];

            // Kunci baris slot database untuk mencegah double booking melebihi kapasitas cabang!
            $lockedSlot = $this->claimSlotWithLock($branch, $bookingDate, $normalizedTime);

            // Hitung layanan terpilih sebagai snapshot
            [$serviceRows, $totalDuration, $estimatedTotal] = $this->prepareServiceSnapshots(
                $data['service_ids'] ?? [],
                $data['custom_service_name'] ?? null,
                isset($data['estimated_duration_minutes']) ? (int) $data['estimated_duration_minutes'] : null
            );

            $dpSetting = $this->dpService->getSetting();
            $dpMode = $isWalkIn && ! ($data['apply_dp_on_walkin'] ?? false)
                ? ($dpSetting->dp_mode === 'mandatory' ? 'mandatory' : 'none')
                : $dpSetting->dp_mode;

            $requiredDp = $this->dpService->calculateRequiredDp($dpSetting, $estimatedTotal);

            // Aturan Wajib #8: Booking yang membutuhkan DP wajib TIDAK dikonfirmasi sebelum DP sah!
            if ($dpMode === 'mandatory' && $requiredDp > 0) {
                $initialStatus = BookingStatus::WaitingDp->value;
                $dpStatus = 'unpaid';
                $holdExpiresAt = now()->addMinutes($dpSetting->payment_deadline_minutes);
                $confirmedAt = null;
            } else {
                $initialStatus = $bookingSource === 'customer_portal'
                    ? BookingStatus::WaitingConfirmation->value
                    : BookingStatus::Confirmed->value;
                $dpStatus = $dpMode === 'optional' && $requiredDp > 0 ? 'unpaid' : 'not_required';
                $holdExpiresAt = null;
                $confirmedAt = $initialStatus === BookingStatus::Confirmed->value ? now() : null;
            }

            $booking = Booking::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'booking_number' => $this->sequenceService->nextNumber('BK', $branch->id),
                'booking_source' => $bookingSource,
                'is_walk_in' => $isWalkIn,
                'customer_id' => $customer->id,
                'fleet_company_id' => $vehicle->fleet_company_id ?? $customer->fleet_company_id,
                'vehicle_id' => $vehicle->id,
                'booking_slot_id' => $lockedSlot->id,
                'booking_date' => $bookingDate,
                'booking_time' => $normalizedTime,
                'estimated_duration_minutes' => $totalDuration,
                'estimated_total' => $estimatedTotal,
                'complaint' => trim((string) $data['complaint']),
                'notes' => $data['notes'] ?? null,
                'status' => $initialStatus,
                'dp_mode_snapshot' => $dpMode,
                'dp_required_amount' => $requiredDp,
                'dp_paid_amount' => 0,
                'dp_status' => $dpStatus,
                'dp_hold_expires_at' => $holdExpiresAt,
                'confirmed_at' => $confirmedAt,
                'created_by' => $actor?->id,
            ]);

            foreach ($serviceRows as $row) {
                BookingServiceItem::query()->create(array_merge($row, [
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'booking_id' => $booking->id,
                ]));
            }

            BookingStatusHistory::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'booking_id' => $booking->id,
                'from_status' => null,
                'to_status' => $initialStatus,
                'changed_by' => $actor?->id,
                'notes' => $isWalkIn ? 'Booking walk-in dibuat.' : 'Booking terjadwal berhasil dibuat.',
                'created_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'booking.created',
                module: 'bookings',
                entity: $booking,
                newValues: [
                    'booking_number' => $booking->booking_number,
                    'status' => $booking->status,
                    'dp_required_amount' => $booking->dp_required_amount,
                    'is_walk_in' => $booking->is_walk_in,
                ],
                branchId: $branch->id,
            );

            return $booking->load(['customer', 'vehicle', 'services', 'branch']);
        });
    }

    public function confirmBooking(Booking $booking, ?string $notes = null): Booking
    {
        return DB::transaction(function () use ($booking, $notes): Booking {
            $locked = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($booking->id);

            if (! in_array($locked->status, [BookingStatus::WaitingConfirmation->value, BookingStatus::WaitingDp->value], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Status booking saat ini tidak dapat dikonfirmasi ulang.'],
                ]);
            }

            // ATURAN WAJIB #8: Dilarang mengonfirmasi booking DP wajib sebelum DP sah!
            if ($locked->dp_mode_snapshot === 'mandatory' && (float) $locked->dp_paid_amount < (float) $locked->dp_required_amount) {
                throw ValidationException::withMessages([
                    'dp_status' => ['Booking dengan kebijakan DP wajib tidak dapat dikonfirmasi sebelum pembayaran DP diverifikasi sah.'],
                ]);
            }

            $oldStatus = $locked->status;
            $locked->update([
                'status' => BookingStatus::Confirmed->value,
                'confirmed_at' => now(),
            ]);

            BookingStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'branch_id' => $locked->branch_id,
                'booking_id' => $locked->id,
                'from_status' => $oldStatus,
                'to_status' => BookingStatus::Confirmed->value,
                'changed_by' => $this->tenantContext->user()?->id,
                'notes' => $notes ?? 'Booking dikonfirmasi oleh petugas bengkel.',
                'created_at' => now(),
            ]);

            $this->auditLogger->log('booking.confirmed', 'bookings', $locked, oldValues: ['status' => $oldStatus], newValues: ['status' => 'confirmed'], branchId: $locked->branch_id);

            return $locked->refresh();
        });
    }

    public function rescheduleBooking(Booking $booking, string $newDate, string $newTime, ?string $notes = null): Booking
    {
        return DB::transaction(function () use ($booking, $newDate, $newTime, $notes): Booking {
            $locked = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($booking->id);

            if (in_array($locked->status, [
                BookingStatus::CheckedIn->value,
                BookingStatus::Completed->value,
                BookingStatus::Cancelled->value,
                BookingStatus::Expired->value,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Booking yang sudah check-in, selesai, dibatalkan, atau kedaluwarsa tidak dapat diubah jadwalnya.'],
                ]);
            }

            $normalizedTime = $this->normalizeSlotTime($newTime);
            if ($locked->booking_date->toDateString() === $newDate && substr((string) $locked->booking_time, 0, 8) === $normalizedTime) {
                return $locked;
            }

            $branch = Branch::withoutTenantScope()->findOrFail($locked->branch_id);
            $newSlot = $this->claimSlotWithLock($branch, $newDate, $normalizedTime);
            $this->releaseSlotWithLock($locked->booking_slot_id);

            $oldSchedule = $locked->booking_date->toDateString().' '.substr((string) $locked->booking_time, 0, 5);

            $locked->update([
                'booking_slot_id' => $newSlot->id,
                'booking_date' => $newDate,
                'booking_time' => $normalizedTime,
            ]);

            BookingStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'branch_id' => $locked->branch_id,
                'booking_id' => $locked->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'changed_by' => $this->tenantContext->user()?->id,
                'notes' => ($notes ? $notes.' — ' : '')."Jadwal diubah dari {$oldSchedule} ke {$newDate} ".substr($normalizedTime, 0, 5),
                'created_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'booking.rescheduled',
                module: 'bookings',
                entity: $locked,
                oldValues: ['schedule' => $oldSchedule],
                newValues: ['schedule' => $newDate.' '.substr($normalizedTime, 0, 5)],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    public function cancelBooking(Booking $booking, string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $reason): Booking {
            $locked = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($booking->id);

            if (in_array($locked->status, [BookingStatus::CheckedIn->value, BookingStatus::Completed->value, BookingStatus::Cancelled->value], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Booking yang sudah check-in, selesai, atau sudah dibatalkan tidak dapat dibatalkan ulang.'],
                ]);
            }

            $oldStatus = $locked->status;
            if ($locked->statusEnum()->occupiesSlot()) {
                $this->releaseSlotWithLock($locked->booking_slot_id);
            }

            $actor = $this->tenantContext->user();

            $locked->update([
                'status' => BookingStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancelled_by' => $actor?->id,
                'cancellation_reason' => $reason,
            ]);

            BookingStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'branch_id' => $locked->branch_id,
                'booking_id' => $locked->id,
                'from_status' => $oldStatus,
                'to_status' => BookingStatus::Cancelled->value,
                'changed_by' => $actor?->id,
                'notes' => 'Dibatalkan: '.$reason,
                'created_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'booking.cancelled',
                module: 'bookings',
                entity: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'cancelled', 'reason' => $reason],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Melepaskan slot booking yang melewati batas waktu pembayaran DP,
     * KECUALI booking yang sedang menunggu verifikasi bukti transfer manual (Aturan Wajib #10).
     */
    public function expireOverdueDpBookings(?int $tenantId = null): int
    {
        $query = Booking::withoutGlobalScopes()
            ->where('status', BookingStatus::WaitingDp->value)
            ->whereNotNull('dp_hold_expires_at')
            ->where('dp_hold_expires_at', '<=', now());

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $candidates = $query->pluck('id');
        $expiredCount = 0;

        foreach ($candidates as $bookingId) {
            DB::transaction(function () use ($bookingId, &$expiredCount): void {
                $locked = Booking::withoutGlobalScopes()->lockForUpdate()->find($bookingId);
                if (! $locked || $locked->status !== BookingStatus::WaitingDp->value) {
                    return;
                }

                // ATURAN WAJIB #10: Slot yang sedang menunggu verifikasi transfer manual DILARANG dilepas otomatis!
                $waitingManualVerification = BookingPayment::withoutGlobalScopes()
                    ->where('booking_id', $locked->id)
                    ->where('status', BookingPaymentStatus::WaitingVerification->value)
                    ->exists();

                if ($waitingManualVerification) {
                    return;
                }

                $this->releaseSlotWithLock($locked->booking_slot_id);

                $locked->update([
                    'status' => BookingStatus::Expired->value,
                    'dp_status' => BookingPaymentStatus::Expired->value,
                ]);

                BookingStatusHistory::withoutGlobalScopes()->create([
                    'tenant_id' => $locked->tenant_id,
                    'branch_id' => $locked->branch_id,
                    'booking_id' => $locked->id,
                    'from_status' => BookingStatus::WaitingDp->value,
                    'to_status' => BookingStatus::Expired->value,
                    'changed_by' => null,
                    'notes' => 'Batas waktu pembayaran DP terlewati; slot dilepas otomatis.',
                    'created_at' => now(),
                ]);

                $expiredCount++;
            });
        }

        return $expiredCount;
    }

    private function claimSlotWithLock(Branch $branch, string $date, string $normalizedTime): BookingSlot
    {
        $slot = BookingSlot::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->whereDate('slot_date', $date)
            ->where('slot_time', $normalizedTime)
            ->lockForUpdate()
            ->first();

        if (! $slot) {
            try {
                BookingSlot::withoutGlobalScopes()->create([
                    'tenant_id' => $branch->tenant_id,
                    'branch_id' => $branch->id,
                    'slot_date' => $date,
                    'slot_time' => $normalizedTime,
                    'capacity' => $branch->slot_capacity_per_hour,
                    'booked_count' => 0,
                    'is_blocked' => false,
                ]);
            } catch (QueryException) {
                // Baris dibuat bersamaan oleh transaksi konkuren; lanjut kunci ulang di bawah.
            }

            $slot = BookingSlot::withoutGlobalScopes()
                ->where('branch_id', $branch->id)
                ->whereDate('slot_date', $date)
                ->where('slot_time', $normalizedTime)
                ->lockForUpdate()
                ->firstOrFail();
        }

        if ($slot->is_blocked || $slot->booked_count >= $slot->capacity) {
            throw ValidationException::withMessages([
                'booking_time' => ["Kapasitas slot servis pada tanggal {$date} jam ".substr($normalizedTime, 0, 5)." telah penuh ({$slot->capacity}/{$slot->capacity}). Silakan pilih jam atau tanggal lain."],
            ]);
        }

        $slot->increment('booked_count');

        return $slot->refresh();
    }

    private function releaseSlotWithLock(?int $slotId): void
    {
        if (! $slotId) {
            return;
        }

        $slot = BookingSlot::withoutGlobalScopes()->lockForUpdate()->find($slotId);
        if ($slot && $slot->booked_count > 0) {
            $slot->decrement('booked_count');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Customer, 1: Vehicle}
     */
    private function resolveCustomerAndVehicle(array $data, bool $isWalkIn): array
    {
        $actor = $this->tenantContext->user();

        if ($actor && $actor->isCustomer()) {
            $customer = Customer::query()->findOrFail($actor->customer_id);
            $vehicle = Vehicle::query()
                ->where('customer_id', $customer->id)
                ->find($data['vehicle_id'] ?? 0);

            if (! $vehicle) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['Kendaraan yang dipilih bukan milik akun pelanggan Anda.'],
                ]);
            }

            return [$customer, $vehicle];
        }

        if ($actor && $actor->isFleetManager()) {
            $vehicle = Vehicle::query()
                ->where('fleet_company_id', $actor->fleet_company_id)
                ->find($data['vehicle_id'] ?? 0);

            if (! $vehicle) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['Kendaraan tidak terdaftar dalam armada perusahaan Anda.'],
                ]);
            }

            $customer = Customer::query()->findOrFail($vehicle->customer_id);

            return [$customer, $vehicle];
        }

        // Jalur Walk-in tanpa pelanggan/kendaraan terdaftar sebelumnya
        $customer = ! empty($data['customer_id'])
            ? Customer::query()->find($data['customer_id'])
            : null;

        if (! $customer && $isWalkIn && ! empty($data['walkin_customer_name']) && ! empty($data['walkin_customer_phone'])) {
            $customer = $this->customerService->createCustomer([
                'customer_type' => 'individual',
                'name' => $data['walkin_customer_name'],
                'phone' => $data['walkin_customer_phone'],
            ]);
        }

        if (! $customer) {
            throw ValidationException::withMessages([
                'customer_id' => ['Pilih pelanggan terdaftar atau lengkapi nama & nomor telepon pelanggan walk-in.'],
            ]);
        }

        $vehicle = ! empty($data['vehicle_id'])
            ? Vehicle::query()->find($data['vehicle_id'])
            : null;

        if (! $vehicle && $isWalkIn && ! empty($data['walkin_plate_number'])) {
            $existingByPlate = Vehicle::query()
                ->where('plate_number', strtoupper(trim((string) $data['walkin_plate_number'])))
                ->first();

            $vehicle = $existingByPlate ?: $this->vehicleService->createVehicle([
                'customer_id' => $customer->id,
                'vehicle_type_id' => (int) $data['walkin_vehicle_type_id'],
                'plate_number' => $data['walkin_plate_number'],
                'brand' => $data['walkin_brand'] ?? 'Umum',
                'model' => $data['walkin_model'] ?? 'Standar',
                'current_odometer' => (int) ($data['walkin_odometer'] ?? 0),
            ]);
        }

        if (! $vehicle) {
            throw ValidationException::withMessages([
                'vehicle_id' => ['Pilih kendaraan terdaftar atau lengkapi data kendaraan walk-in.'],
            ]);
        }

        if ((int) $vehicle->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'vehicle_id' => ['Kendaraan yang dipilih tidak terdaftar atas nama pelanggan tersebut.'],
            ]);
        }

        return [$customer, $vehicle];
    }

    /**
     * @param  array<int, int|string>  $serviceIds
     * @return array{0: list<array<string, mixed>>, 1: int, 2: float}
     */
    private function prepareServiceSnapshots(array $serviceIds, ?string $customServiceName, ?int $manualDuration): array
    {
        $rows = [];
        $totalDuration = 0;
        $estimatedTotal = 0.0;

        $cleanIds = array_values(array_unique(array_map('intval', array_filter($serviceIds))));
        if ($cleanIds !== []) {
            $services = CatalogServiceModel::query()->whereIn('id', $cleanIds)->get();
            foreach ($services as $svc) {
                $price = (float) $svc->base_price;
                $rows[] = [
                    'vehicle_service_id' => $svc->id,
                    'service_code_snapshot' => $svc->code,
                    'service_name' => $svc->name,
                    'estimated_duration_minutes' => $svc->standard_duration_minutes,
                    'unit_price_snapshot' => $price,
                    'qty' => 1,
                    'subtotal_snapshot' => $price,
                ];
                $totalDuration += (int) $svc->standard_duration_minutes;
                $estimatedTotal += $price;
            }
        }

        if ($customServiceName !== null && trim($customServiceName) !== '') {
            $dur = $manualDuration ?? 60;
            $rows[] = [
                'vehicle_service_id' => null,
                'service_code_snapshot' => null,
                'service_name' => trim($customServiceName),
                'estimated_duration_minutes' => $dur,
                'unit_price_snapshot' => 0,
                'qty' => 1,
                'subtotal_snapshot' => 0,
            ];
            $totalDuration += $dur;
        }

        if ($totalDuration === 0) {
            $totalDuration = $manualDuration ?? 60;
        }

        return [$rows, $totalDuration, round($estimatedTotal, 2)];
    }

    private function normalizeSlotTime(string $time): string
    {
        $trimmed = trim($time);
        if (strlen($trimmed) === 5) {
            return $trimmed.':00';
        }

        return substr($trimmed, 0, 8);
    }
}
