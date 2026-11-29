<?php

namespace App\Contracts;

use App\Models\Tenant;

interface VehicleIntegrationInterface
{
    public function providerName(): string;

    /**
     * Pencarian kendaraan pada aplikasi manajemen kendaraan eksternal.
     *
     * @return list<array<string, mixed>>
     */
    public function searchVehicles(Tenant $tenant, string $keyword): array;

    /**
     * Mengambil detail satu kendaraan berdasarkan permanent external_vehicle_id.
     *
     * @return array<string, mixed>|null
     */
    public function getVehicleDetail(Tenant $tenant, string $externalVehicleId): ?array;

    /**
     * Mengirim permintaan registrasi kendaraan baru ke aplikasi kendaraan.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerVehicleRequest(Tenant $tenant, array $payload): array;

    /**
     * Mengirim permintaan sinkronisasi odometer terbaru ke aplikasi kendaraan.
     *
     * @return array<string, mixed>
     */
    public function updateOdometerRequest(Tenant $tenant, string $externalVehicleId, int $odometer): array;

    /**
     * Mengirim riwayat servis Work Order yang telah selesai ke aplikasi manajemen kendaraan.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function pushServiceHistory(Tenant $tenant, array $payload): array;
}
