<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebInterfaceAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_super_admin_panel_pages_and_manual_subscription_activation_work(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@bms-demo.test')->firstOrFail();
        $tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->actingAs($superAdmin)->get('/platform/dashboard')
            ->assertOk()
            ->assertSee('Dashboard Super Admin Platform')
            ->assertSee('Bengkel Maju Jaya');

        $this->actingAs($superAdmin)->get('/platform/tenants')
            ->assertOk()
            ->assertSee('Bengkel Sentosa Motor');

        $this->actingAs($superAdmin)->get("/platform/tenants/{$tenantB->id}")
            ->assertOk()
            ->assertSeeText('Aktivasi & Pengelolaan Subscription Manual');

        $this->actingAs($superAdmin)->get('/platform/subscription-plans')->assertOk();
        $this->actingAs($superAdmin)->get('/platform/audit-logs')->assertOk();

        // Pastikan pemeriksaan tenant oleh Super Admin tercatat beserta tujuannya di audit_logs
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform.tenant_inspected',
            'tenant_id' => $tenantB->id,
        ]);
    }

    public function test_tenant_web_modules_render_real_database_data_and_enforce_rbac_and_cross_tenant_isolation(): void
    {
        $ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $mechanicA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        [$branchB, $customerA, $customerB, $vehicleA, $vehicleB] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $tenantB->id)->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $ownerA->tenant_id)->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $tenantB->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $ownerA->tenant_id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $tenantB->id)->firstOrFail(),
        ]);

        // Owner A dapat membuka seluruh halaman manajemen tenant miliknya
        $this->actingAs($ownerA)->get('/dashboard')->assertOk()->assertSee('Bengkel Maju Jaya');
        $this->actingAs($ownerA)->get('/workshop-profile')->assertOk();
        $this->actingAs($ownerA)->get('/branches')->assertOk()->assertSee('Cabang Bandung Utara');
        $this->actingAs($ownerA)->get('/users')->assertOk();
        $this->actingAs($ownerA)->get('/roles')->assertOk();
        $this->actingAs($ownerA)->get('/customers')->assertOk()->assertSee('Andi Pratama')->assertDontSee('Dewi Lestari Surabaya');
        $this->actingAs($ownerA)->get("/customers/{$customerA->id}")->assertOk();
        $this->actingAs($ownerA)->get('/vehicles')->assertOk()->assertSee('B 1234 ABC')->assertDontSee('L 8899 SBY');
        $this->actingAs($ownerA)->get("/vehicles/{$vehicleA->id}")->assertOk();
        $this->actingAs($ownerA)->get('/vehicle-types')->assertOk()->assertSee('Mobil')->assertSee('Motor')->assertSee('Truk');
        $this->actingAs($ownerA)->get('/subscription')->assertOk();
        $this->actingAs($ownerA)->get('/audit-logs')->assertOk();

        // Manipulasi URL Web ke ID milik Tenant B ditolak (404)
        $this->actingAs($ownerA)->get("/branches/{$branchB->id}")->assertNotFound();
        $this->actingAs($ownerA)->get("/customers/{$customerB->id}")->assertNotFound();
        $this->actingAs($ownerA)->get("/vehicles/{$vehicleB->id}")->assertNotFound();

        // Mekanik tidak dapat membuka halaman manajemen pengguna, role, atau platform admin
        $this->actingAs($mechanicA)->get('/users')->assertForbidden();
        $this->actingAs($mechanicA)->get('/roles')->assertForbidden();
        $this->actingAs($mechanicA)->get('/platform/dashboard')->assertForbidden();
    }
}
