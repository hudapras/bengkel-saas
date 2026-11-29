<?php

namespace Tests\Feature\Phase7;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FleetCompany;
use App\Models\PurchaseOrder;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\Fleet\FleetAnalyticsService;
use App\Services\Inventory\StockForecastService;
use App\Services\Platform\FeatureFlagService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase7StockForecastAndFleetAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakarta;

    private User $superAdmin;

    private User $ownerA;

    private User $saJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->superAdmin = User::query()->whereNull('tenant_id')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->branchJakarta = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_v2_12_stock_forecast_requires_feature_flag_produces_explained_recommendation_without_auto_po_and_evaluates_holdout(): void
    {
        Sanctum::actingAs($this->ownerA);

        // 1. Sebelum feature flag diaktifkan -> wajib ditolak (403)
        $this->getJson('/api/v1/v2/stock-forecast?branch_id='.$this->branchJakarta->id)->assertForbidden();

        // Aktifkan feature flag khusus Tenant A
        app(FeatureFlagService::class)->setFlag($this->superAdmin, StockForecastService::FEATURE_FLAG, true, $this->tenantA->id);

        $part = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail();
        $branchInv = \App\Models\BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchJakarta->id)
            ->where('sparepart_id', $part->id)
            ->firstOrFail();

        // Buat histori pemakaian pada jendela training (45 hari lalu) dan holdout (10 hari lalu)
        for ($i = 0; $i < 4; $i++) {
            $mTrain = StockMovement::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantA->id,
                'branch_id' => $this->branchJakarta->id,
                'branch_inventory_id' => $branchInv->id,
                'sparepart_id' => $part->id,
                'movement_number' => 'SM-TRN-'.($i + 1),
                'movement_type' => 'wo_consume',
                'qty_change' => -5,
                'qty_before' => 25,
                'qty_after' => 20,
                'unit_cost' => 310000,
                'notes' => 'Histori uji holdout training',
                'occurred_at' => now()->subDays(45),
            ]);
            \Illuminate\Support\Facades\DB::table('stock_movements')->where('id', $mTrain->id)->update(['created_at' => now()->subDays(45)]);
        }

        $mHoldout = StockMovement::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchJakarta->id,
            'branch_inventory_id' => $branchInv->id,
            'sparepart_id' => $part->id,
            'movement_number' => 'SM-HLD-1',
            'movement_type' => 'wo_consume',
            'qty_change' => -10,
            'qty_before' => 20,
            'qty_after' => 10,
            'unit_cost' => 310000,
            'notes' => 'Histori uji holdout evaluasi',
            'occurred_at' => now()->subDays(10),
        ]);
        \Illuminate\Support\Facades\DB::table('stock_movements')->where('id', $mHoldout->id)->update(['created_at' => now()->subDays(10)]);

        $poCountBefore = PurchaseOrder::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->count();

        $resp = $this->getJson('/api/v1/v2/stock-forecast?branch_id='.$this->branchJakarta->id.'&window_days=60')
            ->assertOk()
            ->json('data');

        $this->assertFalse($resp['auto_create_po']);
        $this->assertTrue($resp['user_approval_required']);
        // Pastikan TIDAK ada PO otomatis dibuat!
        $this->assertSame($poCountBefore, PurchaseOrder::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->count());

        // Evaluasi akurasi holdout
        $acc = $this->getJson('/api/v1/v2/stock-forecast/accuracy?branch_id='.$this->branchJakarta->id.'&train_days=60&holdout_days=30')
            ->assertOk()
            ->json('data');
        $this->assertGreaterThanOrEqual(1, $acc['items_with_usage_data']);
        $this->assertArrayHasKey('mae', $acc['forecast_metrics']);
        $this->assertArrayHasKey('mae', $acc['static_min_stock_metrics']);
        $this->assertNotEmpty($acc['honest_verdict']);
    }

    public function test_v2_13_fleet_analytics_uses_stable_vehicle_id_and_flags_incomplete_downtime_without_fabricating(): void
    {
        Sanctum::actingAs($this->ownerA);

        $fleetId = $this->postJson('/api/v1/fleet-companies', [
            'code' => 'FLT-V213',
            'name' => 'PT Analitik Armada V2',
        ])->assertCreated()->json('data.id');
        $fleet = FleetCompany::withoutGlobalScopes()->findOrFail($fleetId);

        // Sebelum feature flag aktif -> 403
        $this->getJson("/api/v1/v2/fleet-companies/{$fleetId}/analytics")->assertForbidden();

        app(FeatureFlagService::class)->setFlag($this->superAdmin, FleetAnalyticsService::FEATURE_FLAG, true, $this->tenantA->id);

        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('customer_id', $cust->id)->firstOrFail();
        $this->postJson("/api/v1/fleet-companies/{$fleetId}/vehicles", ['vehicle_id' => $veh->id])->assertOk();

        // WO 1: Selesai dengan entered_at & completed_at valid (selisih tepat 6 jam)
        WorkOrder::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchJakarta->id,
            'wo_number' => 'WO-V213-VALID',
            'customer_id' => $cust->id,
            'fleet_company_id' => $fleet->id,
            'vehicle_id' => $veh->id,
            'created_by' => $this->saJakartaA->id,
            'service_advisor_id' => $this->saJakartaA->id,
            'odometer' => 50000,
            'complaint' => 'Servis valid downtime',
            'status' => WorkOrderStatus::Completed->value,
            'entered_at' => now()->subHours(10),
            'completed_at' => now()->subHours(4),
        ]);

        // WO 2: Selesai TANPA completed_at -> downtime TIDAK BOLEH dikarang, wajib ditandai incomplete!
        WorkOrder::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchJakarta->id,
            'wo_number' => 'WO-V213-INCOMPLETE',
            'customer_id' => $cust->id,
            'fleet_company_id' => $fleet->id,
            'vehicle_id' => $veh->id,
            'created_by' => $this->saJakartaA->id,
            'service_advisor_id' => $this->saJakartaA->id,
            'odometer' => 50100,
            'complaint' => 'Servis tanpa waktu selesai',
            'status' => WorkOrderStatus::Completed->value,
            'entered_at' => now()->subHours(8),
            'completed_at' => null,
        ]);

        $analytics = $this->getJson("/api/v1/v2/fleet-companies/{$fleetId}/analytics")
            ->assertOk()
            ->json('data');

        $vRow = $analytics['vehicles'][0];
        $this->assertSame($veh->id, $vRow['vehicle_id']);
        $this->assertSame($veh->uuid, $vRow['vehicle_uuid']);
        $this->assertSame(1, $vRow['downtime_measured_wo_count']);
        $this->assertSame(1, $vRow['incomplete_downtime_wo_count']);
        $this->assertEquals(6.0, (float) $vRow['total_downtime_hours']);
        $this->assertTrue($vRow['data_incomplete']);
        $this->assertContains('downtime_incomplete_for_some_work_orders', $vRow['data_quality_flags']);
    }
}
