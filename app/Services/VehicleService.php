<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerVehicleHistory;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VehicleService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVehicle(array $data): Vehicle
    {
        return DB::transaction(function () use ($data): Vehicle {
            // TenantScope menjamin customer berasal dari tenant aktif
            $customer = Customer::query()->find($data['customer_id']);
            if (! $customer) {
                throw ValidationException::withMessages([
                    'customer_id' => ['Pelanggan pemilik kendaraan tidak ditemukan dalam bengkel Anda.'],
                ]);
            }

            $typeSetting = TenantVehicleType::query()
                ->where('vehicle_type_id', $data['vehicle_type_id'])
                ->first();

            if ($typeSetting && ! $typeSetting->is_enabled) {
                throw ValidationException::withMessages([
                    'vehicle_type_id' => ['Jenis kendaraan tersebut saat ini dinonaktifkan pada pengaturan bengkel Anda.'],
                ]);
            }

            $plate = $this->normalizePlate((string) $data['plate_number']);
            $vin = ! empty($data['vin']) ? strtoupper(trim((string) $data['vin'])) : null;

            $this->assertNoDuplicateVehicle($plate, $vin);

            $vehicle = Vehicle::query()->create([
                'customer_id' => $customer->id,
                'fleet_company_id' => $customer->fleet_company_id,
                'external_vehicle_id' => $data['external_vehicle_id'] ?? null,
                'vehicle_type_id' => (int) $data['vehicle_type_id'],
                'plate_number' => $plate,
                'vin' => $vin,
                'brand' => trim((string) $data['brand']),
                'model' => trim((string) $data['model']),
                'production_year' => ! empty($data['production_year']) ? (int) $data['production_year'] : null,
                'color' => $data['color'] ?? null,
                'engine_number' => ! empty($data['engine_number']) ? strtoupper(trim((string) $data['engine_number'])) : null,
                'transmission' => $data['transmission'] ?? null,
                'fuel_type' => $data['fuel_type'] ?? null,
                'current_odometer' => (int) ($data['current_odometer'] ?? 0),
                'notes' => $data['notes'] ?? null,
                'integration_status' => ! empty($data['external_vehicle_id']) ? 'synced' : 'local_only',
                'last_synced_at' => ! empty($data['external_vehicle_id']) ? now() : null,
                'status' => $data['status'] ?? 'active',
            ]);

            CustomerVehicleHistory::query()->create([
                'vehicle_id' => $vehicle->id,
                'previous_customer_id' => null,
                'new_customer_id' => $customer->id,
                'plate_number_snapshot' => $vehicle->plate_number,
                'odometer_snapshot' => $vehicle->current_odometer,
                'changed_by' => $this->tenantContext->user()?->id,
                'notes' => 'Registrasi kepemilikan awal kendaraan.',
                'created_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'vehicle.created',
                module: 'vehicles',
                entity: $vehicle,
                newValues: $vehicle->only(['plate_number', 'vin', 'brand', 'model', 'customer_id', 'current_odometer']),
            );

            return $vehicle->load(['customer', 'vehicleType']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateVehicle(Vehicle $vehicle, array $data): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $data): Vehicle {
            $oldValues = $vehicle->only([
                'customer_id',
                'plate_number',
                'vin',
                'brand',
                'model',
                'current_odometer',
                'odometer_needs_verification',
            ]);

            $newCustomerId = isset($data['customer_id']) ? (int) $data['customer_id'] : (int) $vehicle->customer_id;
            $customer = Customer::query()->find($newCustomerId);
            if (! $customer) {
                throw ValidationException::withMessages([
                    'customer_id' => ['Pelanggan pemilik kendaraan tidak valid dalam bengkel Anda.'],
                ]);
            }

            $plate = isset($data['plate_number'])
                ? $this->normalizePlate((string) $data['plate_number'])
                : $vehicle->plate_number;

            $vin = array_key_exists('vin', $data)
                ? (! empty($data['vin']) ? strtoupper(trim((string) $data['vin'])) : null)
                : $vehicle->vin;

            $this->assertNoDuplicateVehicle($plate, $vin, $vehicle->id);

            $oldOdometer = (int) $vehicle->current_odometer;
            $newOdometer = isset($data['current_odometer']) ? (int) $data['current_odometer'] : $oldOdometer;

            $needsVerification = $vehicle->odometer_needs_verification;
            $verificationNote = $vehicle->odometer_verification_note;
            $previousOdometer = $vehicle->previous_odometer;

            if ($newOdometer < $oldOdometer) {
                $previousOdometer = $oldOdometer;
                $needsVerification = true;
                $verificationNote = "Perubahan odometer lebih kecil dari nilai sebelumnya ({$oldOdometer} km -> {$newOdometer} km); wajib verifikasi fisik.";
            } elseif (! empty($data['mark_odometer_verified'])) {
                $needsVerification = false;
                $verificationNote = null;
            }

            $ownerChanged = (int) $vehicle->customer_id !== $customer->id;
            $plateChanged = $vehicle->plate_number !== $plate;
            $previousCustomerId = (int) $vehicle->customer_id;

            $vehicle->update([
                'customer_id' => $customer->id,
                'fleet_company_id' => $customer->fleet_company_id,
                'vehicle_type_id' => isset($data['vehicle_type_id']) ? (int) $data['vehicle_type_id'] : $vehicle->vehicle_type_id,
                'plate_number' => $plate,
                'vin' => $vin,
                'brand' => isset($data['brand']) ? trim((string) $data['brand']) : $vehicle->brand,
                'model' => isset($data['model']) ? trim((string) $data['model']) : $vehicle->model,
                'production_year' => array_key_exists('production_year', $data)
                    ? (! empty($data['production_year']) ? (int) $data['production_year'] : null)
                    : $vehicle->production_year,
                'color' => array_key_exists('color', $data) ? $data['color'] : $vehicle->color,
                'engine_number' => array_key_exists('engine_number', $data)
                    ? (! empty($data['engine_number']) ? strtoupper(trim((string) $data['engine_number'])) : null)
                    : $vehicle->engine_number,
                'transmission' => array_key_exists('transmission', $data) ? $data['transmission'] : $vehicle->transmission,
                'fuel_type' => array_key_exists('fuel_type', $data) ? $data['fuel_type'] : $vehicle->fuel_type,
                'current_odometer' => $newOdometer,
                'previous_odometer' => $previousOdometer,
                'odometer_needs_verification' => $needsVerification,
                'odometer_verification_note' => $verificationNote,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $vehicle->notes,
                'status' => $data['status'] ?? $vehicle->status,
            ]);

            // Jangan pernah menghapus riwayat ketika pemilik atau plat nomor berubah
            if ($ownerChanged || $plateChanged) {
                CustomerVehicleHistory::query()->create([
                    'vehicle_id' => $vehicle->id,
                    'previous_customer_id' => $previousCustomerId,
                    'new_customer_id' => $customer->id,
                    'plate_number_snapshot' => $plate,
                    'odometer_snapshot' => $newOdometer,
                    'changed_by' => $this->tenantContext->user()?->id,
                    'notes' => $ownerChanged
                        ? 'Perubahan kepemilikan pelanggan kendaraan.'
                        : 'Pembaruan nomor polisi kendaraan.',
                    'created_at' => now(),
                ]);
            }

            if ($newOdometer < $oldOdometer) {
                $this->auditLogger->log(
                    action: 'vehicle.odometer_anomaly_flagged',
                    module: 'vehicles',
                    entity: $vehicle,
                    oldValues: ['current_odometer' => $oldOdometer],
                    newValues: ['current_odometer' => $newOdometer, 'odometer_needs_verification' => true],
                );
            }

            $this->auditLogger->log(
                action: 'vehicle.updated',
                module: 'vehicles',
                entity: $vehicle,
                oldValues: $oldValues,
                newValues: $vehicle->only([
                    'customer_id',
                    'plate_number',
                    'vin',
                    'brand',
                    'model',
                    'current_odometer',
                    'odometer_needs_verification',
                ]),
            );

            return $vehicle->load(['customer', 'vehicleType']);
        });
    }

    private function normalizePlate(string $plate): string
    {
        return strtoupper((string) preg_replace('/\s+/', ' ', trim($plate)));
    }

    private function assertNoDuplicateVehicle(string $plate, ?string $vin, ?int $ignoreId = null): void
    {
        $plateQuery = Vehicle::query()->where('plate_number', $plate);
        if ($ignoreId !== null) {
            $plateQuery->whereKeyNot($ignoreId);
        }

        if ($plateQuery->exists()) {
            throw ValidationException::withMessages([
                'plate_number' => ["Kendaraan dengan plat nomor {$plate} sudah terdaftar di bengkel Anda."],
            ]);
        }

        if ($vin !== null && $vin !== '') {
            $vinQuery = Vehicle::query()->where('vin', $vin);
            if ($ignoreId !== null) {
                $vinQuery->whereKeyNot($ignoreId);
            }

            if ($vinQuery->exists()) {
                throw ValidationException::withMessages([
                    'vin' => ["Kendaraan dengan nomor rangka (VIN) {$vin} sudah terdaftar di bengkel Anda."],
                ]);
            }
        }
    }
}
