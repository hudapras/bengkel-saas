<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantIsolationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $ownerA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_tenant_a_cannot_read_modify_or_delete_any_tenant_b_resources_via_api_or_url_id_tampering(): void
    {
        $ctx = app(TenantContext::class);

        [$branchB, $customerB, $vehicleB, $roleB] = $ctx->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
            Role::query()->where('tenant_id', $this->tenantB->id)->where('slug', 'manager')->firstOrFail(),
        ]);

        Sanctum::actingAs($this->ownerA);

        // 1. Listing hanya mengembalikan data milik Tenant A
        $customersJson = $this->getJson('/api/v1/customers')->assertOk()->json('data');
        foreach ($customersJson as $item) {
            $this->assertNotEquals($customerB->id, $item['id']);
        }

        $vehiclesJson = $this->getJson('/api/v1/vehicles')->assertOk()->json('data');
        foreach ($vehiclesJson as $item) {
            $this->assertNotEquals($vehicleB->id, $item['id']);
        }

        // 2. Manipulasi ID URL lintas-tenant harus ditolak (404 karena terisolasi di level query scope)
        $this->getJson("/api/v1/branches/{$branchB->id}")->assertNotFound();
        $this->putJson("/api/v1/branches/{$branchB->id}", ['name' => 'Bajak Cabang B'])->assertNotFound();

        $this->getJson("/api/v1/customers/{$customerB->id}")->assertNotFound();
        $this->putJson("/api/v1/customers/{$customerB->id}", ['name' => 'Bajak Pelanggan B', 'phone' => '08000'])->assertNotFound();

        $this->getJson("/api/v1/vehicles/{$vehicleB->id}")->assertNotFound();
        $this->putJson("/api/v1/vehicles/{$vehicleB->id}", ['plate_number' => 'B 9999 HACK'])->assertNotFound();

        $this->getJson("/api/v1/users/{$this->ownerB->id}")->assertNotFound();
        $this->deleteJson("/api/v1/users/{$this->ownerB->id}")->assertNotFound();

        $this->putJson("/api/v1/roles/{$roleB->id}", ['name' => 'Hack Role B'])->assertNotFound();

        // Pastikan data Tenant B di database sama sekali tidak berubah
        $this->assertSame('L 8899 SBY', $vehicleB->fresh()->plate_number);
        $this->assertSame('active', $this->ownerB->fresh()->status);
    }

    public function test_frontend_cannot_spoof_tenant_id_or_link_foreign_tenant_customer(): void
    {
        $customerB = app(TenantContext::class)->withoutScope(
            fn () => Customer::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail()
        );

        Sanctum::actingAs($this->ownerA);

        // Percobaan injeksi tenant_id milik Tenant B melalui payload ditolak middleware 403
        $this->postJson('/api/v1/customers', [
            'tenant_id' => $this->tenantB->id,
            'customer_type' => 'individual',
            'name' => 'Spoof Tenant',
            'phone' => '081200009999',
        ])->assertForbidden();

        // Percobaan menautkan kendaraan baru milik Tenant A ke customer_id milik Tenant B ditolak TenantRule (422)
        $this->postJson('/api/v1/vehicles', [
            'customer_id' => $customerB->id,
            'vehicle_type_id' => 1,
            'plate_number' => 'B 7070 TES',
            'brand' => 'Toyota',
            'model' => 'Yaris',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);
    }

    public function test_tenant_file_storage_and_csv_exports_are_strictly_tenant_isolated(): void
    {
        Storage::fake('local');

        $ctx = app(TenantContext::class);
        $storageService = app(TenantStorageService::class);

        // Unggah logo privat sebagai Tenant B
        $ctx->setUser($this->ownerB);
        $ctx->setTenant($this->tenantB);
        $fileB = $storageService->storeUploadedFile(
            UploadedFile::fake()->create('logo-b.png', 64, 'image/png'),
            'logo'
        );
        $ctx->clear();

        // Tenant B berhak mengakses berkasnya sendiri
        $this->actingAs($this->ownerB)
            ->get("/tenant-files/{$fileB->uuid}")
            ->assertOk();

        // Tenant A DILARANG mengakses berkas privat milik Tenant B
        $this->actingAs($this->ownerA)
            ->get("/tenant-files/{$fileB->uuid}")
            ->assertForbidden();

        // Ekspor CSV oleh Tenant A hanya memuat kendaraan Tenant A dan tidak pernah bocor kendaraan Tenant B (L 8899 SBY)
        Sanctum::actingAs($this->ownerA);
        $exportResponse = $this->get('/api/v1/vehicles/export');
        $exportResponse->assertOk();
        $csvContent = $exportResponse->streamedContent();

        $this->assertStringContainsString('B 1234 ABC', $csvContent);
        $this->assertStringNotContainsString('L 8899 SBY', $csvContent);
    }
}
