<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Jobs\RetryVehicleIntegrationEventJob;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\TenantVehicleType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class CustomerVehicleIntegrationAndSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private User $ownerA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_customer_and_vehicle_crud_duplicate_prevention_ownership_history_and_odometer_flag(): void
    {
        Sanctum::actingAs($this->ownerA);

        $custRes = $this->postJson('/api/v1/customers', [
            'customer_type' => 'individual',
            'name' => 'Surya Darma',
            'phone' => '081277776666',
            'city' => 'Depok',
        ])->assertCreated();

        $newCustomerId = $custRes->json('data.id');
        $mobilType = VehicleType::query()->where('code', 'mobil')->firstOrFail();

        // Duplikasi plat nomor dalam satu tenant harus ditolak
        $this->postJson('/api/v1/vehicles', [
            'customer_id' => $newCustomerId,
            'vehicle_type_id' => $mobilType->id,
            'plate_number' => 'B 1234 ABC', // Sudah ada di seeder Tenant A
            'brand' => 'Toyota',
            'model' => 'Avanza',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['plate_number']);

        // Buat kendaraan baru yang valid
        $vehRes = $this->postJson('/api/v1/vehicles', [
            'customer_id' => $newCustomerId,
            'vehicle_type_id' => $mobilType->id,
            'plate_number' => 'B 5566 DPK',
            'vin' => 'MHKNEWVIN00055661',
            'brand' => 'Mitsubishi',
            'model' => 'Xpander Ultimate',
            'production_year' => 2024,
            'current_odometer' => 20000,
        ])->assertCreated();

        $vehicleId = $vehRes->json('data.id');

        // Perubahan pemilik & penurunan odometer harus mencatat riwayat & flag verifikasi
        $existingCustomer = app(TenantContext::class)->withoutScope(
            fn () => Customer::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('customer_code', 'CUST-0001')
                ->firstOrFail()
        );

        $updateRes = $this->putJson("/api/v1/vehicles/{$vehicleId}", [
            'customer_id' => $existingCustomer->id,
            'current_odometer' => 15000, // Lebih rendah dari 20000!
        ])->assertOk();

        $updateRes->assertJsonPath('data.odometer_needs_verification', true)
            ->assertJsonPath('data.previous_odometer', 20000);

        $this->assertDatabaseCount('customer_vehicle_histories', 2); // 1 registrasi awal + 1 pindah pemilik
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'vehicle.odometer_anomaly_flagged',
            'entity_id' => (string) $vehicleId,
        ]);
    }

    public function test_disabling_vehicle_type_blocks_new_vehicles_without_losing_historical_vehicles(): void
    {
        Sanctum::actingAs($this->ownerA);

        $trukType = VehicleType::query()->where('code', 'truk')->firstOrFail();
        $trukSetting = app(TenantContext::class)->withoutScope(
            fn () => TenantVehicleType::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('vehicle_type_id', $trukType->id)
                ->firstOrFail()
        );

        // Nonaktifkan jenis Truk untuk Tenant A
        $this->putJson("/api/v1/vehicle-types/{$trukSetting->id}/settings", [
            'is_enabled' => false,
            'service_interval_km' => 15000,
            'service_interval_months' => 4,
        ])->assertOk()
            ->assertJsonPath('data.is_enabled', false);

        // Kendaraan truk lama (B 9012 LOG) tetap utuh dan bisa diakses
        $this->getJson('/api/v1/vehicles?q=9012')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Pendaftaran truk baru ditolak karena jenis kendaraan dinonaktifkan
        $customer = app(TenantContext::class)->withoutScope(
            fn () => Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail()
        );

        $this->postJson('/api/v1/vehicles', [
            'customer_id' => $customer->id,
            'vehicle_type_id' => $trukType->id,
            'plate_number' => 'B 9777 TRK',
            'brand' => 'Isuzu',
            'model' => 'Elf NMR',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['vehicle_type_id']);
    }

    public function test_vehicle_integration_foundation_mock_provider_and_retry_job_work(): void
    {
        Sanctum::actingAs($this->ownerA);

        $this->getJson('/api/v1/integrations/vehicles/search?q=Suzuki')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->getJson('/api/v1/integrations/vehicles/EXT-VEH-MOCK-201')
            ->assertOk()
            ->assertJsonPath('data.brand', 'Suzuki');

        $localVehicle = app(TenantContext::class)->withoutScope(
            fn () => Vehicle::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('plate_number', 'B 4567 XYZ')
                ->firstOrFail()
        );

        // Simulasikan kegagalan sinkronisasi awal lalu pulihkan lewat RetryVehicleIntegrationEventJob
        $failRes = $this->postJson("/api/v1/integrations/vehicles/{$localVehicle->id}/register-request", [
            'simulate_failure' => true,
        ])->assertOk();

        $this->assertSame('retrying', $failRes->json('data.status'));
        $this->assertSame('sync_failed', $localVehicle->fresh()->integration_status);

        $event = \App\Models\IntegrationEvent::withoutTenantScope()
            ->where('event_uuid', $failRes->json('data.event_uuid'))
            ->firstOrFail();

        $job = new RetryVehicleIntegrationEventJob($this->tenantA->id, $event->id);
        $job->handle(app(TenantContext::class), app(\App\Services\Integration\VehicleIntegrationService::class));

        $this->assertSame('succeeded', $event->fresh()->status);
        $this->assertSame('synced', $localVehicle->fresh()->integration_status);
        $this->assertNotEmpty($localVehicle->fresh()->external_vehicle_id);
    }

    public function test_expired_subscription_blocks_mutations_but_allows_read_and_export_and_audit_log_is_immutable(): void
    {
        // Ubah subscription Tenant A menjadi expired
        $sub = $this->tenantA->currentSubscription;
        $sub->update([
            'status' => SubscriptionStatus::Expired->value,
            'ends_at' => now()->subDay(),
        ]);

        Sanctum::actingAs($this->ownerA);

        // Mutasi baru diblokir (403 SUBSCRIPTION_INACTIVE)
        $this->postJson('/api/v1/customers', [
            'customer_type' => 'individual',
            'name' => 'Ditolak Saat Expired',
            'phone' => '081200001111',
        ])->assertForbidden()
            ->assertJsonPath('error_code', 'SUBSCRIPTION_INACTIVE');

        // Pembacaan dan ekspor data historis tetap diizinkan
        $this->getJson('/api/v1/customers')->assertOk();
        $this->get('/api/v1/customers/export')->assertOk();

        // Pastikan AuditLog tidak dapat dimanipulasi / dihapus
        $log = AuditLog::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered.action']);
    }
}
