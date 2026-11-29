<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BranchAndRbacAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_owner_sees_all_branches_while_staff_only_accesses_assigned_branches(): void
    {
        $owner = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $serviceAdvisor = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail(); // Hanya ditugaskan di JKT-SLT

        $branchBandung = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('branch_code', 'BDG-UTR')
                ->firstOrFail()
        );

        // Owner melihat kedua cabang (JKT-SLT & BDG-UTR)
        Sanctum::actingAs($owner);
        $ownerBranches = $this->getJson('/api/v1/branches')->assertOk()->json('data');
        $this->assertCount(2, $ownerBranches);

        // Service Advisor hanya melihat 1 cabang yang ditugaskan kepadanya
        Sanctum::actingAs($serviceAdvisor);
        $saBranches = $this->getJson('/api/v1/branches')->assertOk()->json('data');
        $this->assertCount(1, $saBranches);
        $this->assertSame('JKT-SLT', $saBranches[0]['branch_code']);

        // SA ditolak mengakses detail cabang Bandung maupun mengirim X-Branch-ID cabang Bandung
        $this->getJson("/api/v1/branches/{$branchBandung->id}")->assertForbidden();
        $this->withHeader('X-Branch-ID', (string) $branchBandung->id)
            ->getJson('/api/v1/customers')
            ->assertForbidden();
    }

    public function test_granular_rbac_blocks_mechanic_and_restricts_customer_and_fleet_roles(): void
    {
        $mechanic = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $customerUser = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
        $fleetUser = User::query()->where('email', 'fleet@majujaya.demo.test')->firstOrFail();

        // Mekanik tidak boleh mengelola user, cabang baru, atau role
        Sanctum::actingAs($mechanic);
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/users', [])->assertForbidden();
        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/audit-logs')->assertForbidden();

        // Pelanggan hanya melihat kendaraannya sendiri (2 unit pribadi), tidak bisa melihat truk armada perusahaan lain
        Sanctum::actingAs($customerUser);
        $custVehicles = $this->getJson('/api/v1/vehicles')->assertOk()->json('data');
        $this->assertCount(2, $custVehicles);

        $fleetTruck = app(TenantContext::class)->withoutScope(
            fn () => Vehicle::withoutTenantScope()->where('plate_number', 'B 9012 LOG')->firstOrFail()
        );
        $this->getJson("/api/v1/vehicles/{$fleetTruck->id}")->assertForbidden();

        // Fleet Manager hanya melihat kendaraan armadanya sendiri (1 truk perusahaan)
        Sanctum::actingAs($fleetUser);
        $fleetVehicles = $this->getJson('/api/v1/vehicles')->assertOk()->json('data');
        $this->assertCount(1, $fleetVehicles);
        $this->assertSame('B 9012 LOG', $fleetVehicles[0]['plate_number']);
    }

    public function test_super_admin_can_manage_tenants_on_platform_scope_and_is_separated_from_tenant_scope(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@bms-demo.test')->firstOrFail();
        $ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();

        // Owner biasa ditolak mengakses endpoint Super Admin
        Sanctum::actingAs($ownerA);
        $this->getJson('/api/v1/tenants')->assertForbidden();

        // Super Admin dapat melihat & membuat tenant di platform scope
        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/v1/tenants')->assertOk();

        $createRes = $this->postJson('/api/v1/tenants', [
            'name' => 'Bengkel Karya Mandiri',
            'owner_name' => 'Hadi Wijaya',
            'owner_email' => 'owner@karyamandiri.test',
            'owner_password' => 'Password123!',
            'email' => 'kontak@karyamandiri.test',
            'phone' => '0217778888',
        ]);
        $createRes->assertCreated()
            ->assertJsonPath('data.name', 'Bengkel Karya Mandiri');

        // Super Admin tidak tercampur langsung ke endpoint operasional tenant
        $this->getJson('/api/v1/customers')->assertForbidden();
    }
}
