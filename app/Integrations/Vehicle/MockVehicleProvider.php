<?php

namespace App\Integrations\Vehicle;

use App\Contracts\VehicleIntegrationInterface;
use App\Models\Tenant;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mock provider untuk pengujian fondasi integrasi aplikasi kendaraan
 * sebelum kontrak API eksternal aktual tersedia.
 */
class MockVehicleProvider implements VehicleIntegrationInterface
{
    public function providerName(): string
    {
        return 'mock_vehicle_provider';
    }

    public function searchVehicles(Tenant $tenant, string $keyword): array
    {
        $needle = strtolower(trim($keyword));
        if ($needle === 'simulate_error') {
            throw new RuntimeException('Simulasi gangguan koneksi ke Aplikasi Kendaraan.');
        }

        $catalog = $this->sampleCatalog();
        if ($needle === '') {
            return array_values($catalog);
        }

        return array_values(array_filter($catalog, function (array $item) use ($needle): bool {
            return str_contains(strtolower($item['plate_reference']), $needle)
                || str_contains(strtolower($item['vin']), $needle)
                || str_contains(strtolower($item['brand']), $needle)
                || str_contains(strtolower($item['model']), $needle)
                || str_contains(strtolower($item['external_vehicle_id']), $needle)
                || str_contains(strtolower($item['owner_name']), $needle);
        }));
    }

    public function getVehicleDetail(Tenant $tenant, string $externalVehicleId): ?array
    {
        $catalog = $this->sampleCatalog();

        return $catalog[$externalVehicleId] ?? null;
    }

    public function registerVehicleRequest(Tenant $tenant, array $payload): array
    {
        if (($payload['simulate_failure'] ?? false) === true) {
            throw new RuntimeException('Simulasi kegagalan registrasi kendaraan pada provider eksternal.');
        }

        return [
            'accepted' => true,
            'external_vehicle_id' => 'EXT-VEH-'.strtoupper(Str::random(8)),
            'status' => 'synced',
            'synced_at' => now()->toIso8601String(),
        ];
    }

    public function updateOdometerRequest(Tenant $tenant, string $externalVehicleId, int $odometer): array
    {
        if ($externalVehicleId === 'EXT-FAIL-RETRY') {
            throw new RuntimeException('Simulasi timeout jaringan sinkronisasi odometer.');
        }

        return [
            'accepted' => true,
            'external_vehicle_id' => $externalVehicleId,
            'acknowledged_odometer' => $odometer,
            'synced_at' => now()->toIso8601String(),
        ];
    }

    public function pushServiceHistory(Tenant $tenant, array $payload): array
    {
        $extId = (string) ($payload['external_vehicle_id'] ?? '');
        if ($extId === 'EXT-FAIL-HISTORY' || ($payload['simulate_failure'] ?? false) === true) {
            throw new RuntimeException('Simulasi gangguan koneksi sinkronisasi riwayat servis ke Aplikasi Kendaraan.');
        }

        return [
            'accepted' => true,
            'external_history_id' => 'EXT-HIST-'.strtoupper(Str::random(10)),
            'external_vehicle_id' => $extId ?: 'LOCAL-LINKED',
            'work_order_uuid' => $payload['work_order_uuid'] ?? null,
            'synced_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Data contoh netral tanpa mengasumsikan skema proprietary database aplikasi lain.
     *
     * @return array<string, array<string, mixed>>
     */
    private function sampleCatalog(): array
    {
        return [
            'EXT-VEH-BMJ-001' => [
                'external_vehicle_id' => 'EXT-VEH-BMJ-001',
                'vehicle_type_code' => 'mobil',
                'plate_reference' => 'B 1234 ABC',
                'vin' => 'MHKM5EA3JPK000101',
                'brand' => 'Toyota',
                'model' => 'Kijang Innova Zenix',
                'production_year' => 2024,
                'current_odometer' => 24500,
                'owner_external_id' => 'EXT-OWN-101',
                'owner_name' => 'Andi Pratama',
                'owner_phone' => '081290001111',
            ],
            'EXT-VEH-MOCK-201' => [
                'external_vehicle_id' => 'EXT-VEH-MOCK-201',
                'vehicle_type_code' => 'mobil',
                'plate_reference' => 'D 7788 KLM',
                'vin' => 'MHYKZE81S00201999',
                'brand' => 'Suzuki',
                'model' => 'XL7 Hybrid',
                'production_year' => 2025,
                'current_odometer' => 15200,
                'owner_external_id' => 'EXT-OWN-201',
                'owner_name' => 'Rizky Ramadhan',
                'owner_phone' => '081322223333',
            ],
            'EXT-VEH-MOCK-202' => [
                'external_vehicle_id' => 'EXT-VEH-MOCK-202',
                'vehicle_type_code' => 'truk',
                'plate_reference' => 'B 9555 TRK',
                'vin' => 'MJEFG8JPK00202777',
                'brand' => 'Hino',
                'model' => 'Dutro 136 HD',
                'production_year' => 2023,
                'current_odometer' => 64100,
                'owner_external_id' => 'EXT-OWN-202',
                'owner_name' => 'PT Ekspedisi Cepat Mandiri',
                'owner_phone' => '0214445566',
            ],
        ];
    }
}
