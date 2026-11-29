<?php

namespace Tests\Feature\Phase6;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Platform\FeatureFlagService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase6ScaleMaturityBiAndLoadTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $superAdmin;

    private User $ownerA;

    private User $ownerB;

    private User $saJakartaA;

    private Branch $branchBandung;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();
        $this->superAdmin = User::query()->whereNull('tenant_id')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->branchBandung = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase6_platform_usage_feature_flags_quick_lookup_isolation_and_executive_bi_dashboard(): void
    {
        // 1. Tahap A & C: Platform Usage & Feature Flags (hanya Super Admin!)
        Sanctum::actingAs($this->ownerA);
        $this->getJson('/api/v1/platform/usage')->assertForbidden();
        $this->putJson('/api/v1/platform/feature-flags', [
            'flag_key' => 'bi_executive_dashboard',
            'is_enabled' => true,
        ])->assertForbidden();

        Sanctum::actingAs($this->superAdmin);
        $usage = $this->getJson('/api/v1/platform/usage')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(2, $usage['platform_totals']['tenants_active']);
        $this->assertGreaterThanOrEqual(3, $usage['platform_totals']['branches_total']);

        // Feature flag global false, override khusus Tenant A true -> Tenant B tetap false!
        $this->putJson('/api/v1/platform/feature-flags', [
            'flag_key' => 'async_heavy_export',
            'is_enabled' => false,
            'rollout_notes' => 'Rollout bertahap pilot tenant A',
        ])->assertOk();
        $this->putJson('/api/v1/platform/feature-flags', [
            'flag_key' => 'async_heavy_export',
            'tenant_id' => $this->tenantA->id,
            'is_enabled' => true,
            'rollout_notes' => 'Aktif khusus Tenant A',
        ])->assertOk();

        $ff = app(FeatureFlagService::class);
        $this->assertTrue($ff->isEnabled('async_heavy_export', $this->tenantA->id));
        $this->assertFalse($ff->isEnabled('async_heavy_export', $this->tenantB->id));

        // 2. Tahap D: Quick Lookup terpadu Pelanggan & Kendaraan terisolasi ketat antar tenant!
        $vehTenantB = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantB->id)->firstOrFail();
        $custTenantA = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();

        Sanctum::actingAs($this->ownerA);
        $lookupA = $this->getJson('/api/v1/quick-lookup?q='.urlencode(substr($custTenantA->name, 0, 4)))
            ->assertOk()
            ->json('data');
        $this->assertNotEmpty($lookupA['customers']);

        $lookupCross = $this->getJson('/api/v1/quick-lookup?q='.urlencode($vehTenantB->plate_number))
            ->assertOk()
            ->json('data');
        $this->assertEmpty($lookupCross['vehicles']);

        // 3. Tahap E: Executive BI Dashboard + Disclaimer Jujur + Isolasi Cabang
        $bi = $this->getJson('/api/v1/reports/executive-bi')->assertOk()->json('data');
        $this->assertStringContainsString('BUKAN Laba Bersih', $bi['disclaimer']);
        $this->assertArrayHasKey('repeat_service_vehicle_rate_pct', $bi['kpis']);
        $this->assertArrayHasKey('booking_cancellation_rate_pct', $bi['kpis']);
        $this->assertArrayHasKey('avg_work_order_completion_hours', $bi['kpis']);
        $this->assertArrayHasKey('fleet_receivables_total', $bi['kpis']);

        // SA Jakarta tidak boleh melihat BI Cabang Bandung (403)!
        Sanctum::actingAs($this->saJakartaA);
        $this->getJson('/api/v1/reports/executive-bi?branch_id='.$this->branchBandung->id)->assertForbidden();
    }

    public function test_phase6b_repeatable_burst_load_test_meets_prd_p95_under_2_seconds(): void
    {
        Sanctum::actingAs($this->ownerA);

        $targets = [
            '/api/v1/health',
            '/api/v1/quick-lookup?q=B',
            '/api/v1/work-orders',
            '/api/v1/invoices',
            '/api/v1/reports/executive-bi',
        ];

        $latenciesMs = [];
        for ($round = 0; $round < 8; $round++) {
            foreach ($targets as $ep) {
                $t0 = microtime(true);
                $this->getJson($ep)->assertOk();
                $latenciesMs[] = (int) round((microtime(true) - $t0) * 1000);
            }
        }

        sort($latenciesMs);
        $count = count($latenciesMs);
        $p95Idx = (int) ceil($count * 0.95) - 1;
        $p95Ms = $latenciesMs[max(0, min($count - 1, $p95Idx))];

        $this->assertSame(40, $count);
        $this->assertLessThan(2000, $p95Ms, "P95 burst load test ({$p95Ms}ms) melebihi batas PRD 2000ms.");
    }
}
