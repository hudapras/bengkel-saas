<?php

namespace Tests\Feature\Phase4C;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\EstimateTierApproval;
use App\Models\FleetCompany;
use App\Models\FleetVehiclePlacementHistory;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class AdvancedFleetManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakarta;

    private User $ownerA;

    private User $saJakartaA;

    private User $warehouseJakartaA;

    private User $cashierJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();

        $this->branchJakarta = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    /**
     * @return array{0: Customer, 1: Vehicle}
     */
    private function createCustomerAndVehicle(Tenant $tenant, string $plate): array
    {
        $vehType = Vehicle::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('vehicle_type_id');
        $cust = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'customer_code' => 'CST-FLT-'.random_int(1000, 9999),
            'customer_type' => 'corporate',
            'name' => 'Unit Korporasi '.$plate,
            'phone' => '0812'.random_int(10000000, 99999999),
            'status' => 'active',
        ]);

        $veh = Vehicle::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $cust->id,
            'vehicle_type_id' => $vehType,
            'plate_number' => $plate,
            'brand' => 'Mitsubishi',
            'model' => 'Colt Diesel',
            'current_odometer' => 55000,
            'status' => 'active',
        ]);

        return [$cust, $veh];
    }

    public function test_phase4c_divisions_immutable_placement_history_and_multi_tier_approval_cannot_skip_tiers(): void
    {
        Sanctum::actingAs($this->ownerA);

        // 1. Buat Perusahaan Armada + 2 Divisi (Logistik & Operasional Direksi)
        $fleetId = $this->postJson('/api/v1/fleet-companies', [
            'code' => 'FLT-NUSANTARA',
            'name' => 'PT Nusantara Ekspedisi Terpadu',
            'credit_limit' => 100000000,
            'payment_term_days' => 30,
        ])->assertCreated()->json('data.id');
        $fleet = FleetCompany::withoutGlobalScopes()->findOrFail($fleetId);

        $divLogistikId = $this->postJson("/api/v1/fleet-companies/{$fleetId}/divisions", [
            'code' => 'DIV-LOG',
            'name' => 'Divisi Logistik',
        ])->assertCreated()->json('data.id');

        $divDireksiId = $this->postJson("/api/v1/fleet-companies/{$fleetId}/divisions", [
            'code' => 'DIV-DIR',
            'name' => 'Divisi Kendaraan Direksi',
        ])->assertCreated()->json('data.id');

        // 2. Buat 3 akun Fleet User: Supervisor Logistik (Tier 1), Direktur Armada (Tier 2), dan Driver (tanpa hak approve)
        $fleetRole = Role::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->where('slug', 'fleet_manager')
            ->firstOrFail();

        $tier1Spv = User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'fleet_company_id' => $fleetId,
            'name' => 'Spv Logistik Tier 1',
            'email' => 'spv.tier1@nusantara.id',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $tier1Spv->roles()->sync([$fleetRole->id]);

        $tier2Dir = User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'fleet_company_id' => $fleetId,
            'name' => 'Direktur Armada Tier 2',
            'email' => 'dir.tier2@nusantara.id',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $tier2Dir->roles()->sync([$fleetRole->id]);

        $driverUser = User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'fleet_company_id' => $fleetId,
            'name' => 'Pengemudi Armada',
            'email' => 'driver@nusantara.id',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $driverUser->roles()->sync([$fleetRole->id]);

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/pics", [
            'user_id' => $tier1Spv->id,
            'fleet_division_id' => $divLogistikId,
            'fleet_role' => 'pic_approver',
            'approval_limit' => 2000000,
        ])->assertOk();

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/pics", [
            'user_id' => $tier2Dir->id,
            'fleet_division_id' => null, // Lintas seluruh divisi
            'fleet_role' => 'pic_approver',
            'approval_limit' => 25000000,
        ])->assertOk();

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/pics", [
            'user_id' => $driverUser->id,
            'fleet_division_id' => $divLogistikId,
            'fleet_role' => 'driver',
        ])->assertOk();

        // Konfigurasi Multi-Tier Approval:
        // Tier 1 (0 s/d Rp 2.000.000) oleh Spv Tier 1
        // Tier 2 (> Rp 2.000.000 s/d Rp 20.000.000) oleh Direktur Tier 2
        $this->postJson("/api/v1/fleet-companies/{$fleetId}/approval-tiers", [
            'tier_level' => 1,
            'tier_name' => 'Supervisor Operasional',
            'min_amount' => 0,
            'max_amount' => 2000000,
            'approver_user_id' => $tier1Spv->id,
        ])->assertCreated();

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/approval-tiers", [
            'tier_level' => 2,
            'tier_name' => 'Direktur Armada',
            'min_amount' => 2000001,
            'max_amount' => 20000000,
            'approver_user_id' => $tier2Dir->id,
        ])->assertCreated();

        // 3. Tempatkan unit kendaraan pada Divisi Direksi lalu mutasikan ke Divisi Logistik -> cek riwayat penempatan immutable!
        [$cust, $veh] = $this->createCustomerAndVehicle($this->tenantA, 'B 9401 LOG');

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/vehicles", [
            'vehicle_id' => $veh->id,
            'fleet_division_id' => $divDireksiId,
            'notes' => 'Penempatan awal di divisi direksi',
        ])->assertOk();

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/vehicles", [
            'vehicle_id' => $veh->id,
            'fleet_division_id' => $divLogistikId,
            'notes' => 'Mutasi ke armada distribusi logistik',
        ])->assertOk();

        $histories = FleetVehiclePlacementHistory::withoutGlobalScopes()
            ->where('vehicle_id', $veh->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $histories);
        $this->assertSame($divDireksiId, $histories[1]->from_division_id);
        $this->assertSame($divLogistikId, $histories[1]->to_division_id);

        // Pastikan riwayat penempatan tidak dapat diubah (immutable)
        $immutabilityCaught = false;
        try {
            $histories[0]->update(['notes' => 'Manipulasi ilegal']);
        } catch (LogicException) {
            $immutabilityCaught = true;
        }
        $this->assertTrue($immutabilityCaught);

        // 4. Buat WO & Estimasi V1 senilai Rp 4.500.000 (> Rp 2.000.000 -> WAJIB Tahap 1 LALU Tahap 2!)
        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 82000,
            'complaint' => 'Overhaul kopling & rem truk logistik',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Paket Overhaul Transmisi & Kopling',
            'qty' => 1,
            'unit_price' => 4500000,
            'tax_rate' => 0,
        ])->assertCreated();

        $ver1Id = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'send_now' => true,
        ])->assertCreated()->json('data.versions.0.id');

        // ATURAN #2: Driver tanpa kewenangan ditolak (403)
        Sanctum::actingAs($driverUser);
        $this->postJson("/api/v1/estimate-versions/{$ver1Id}/decide", [
            'decision' => 'approved',
        ])->assertForbidden();

        // ATURAN #1: Direktur Tier 2 mencoba MELOMPATI Tier 1 -> WAJIB DITOLAK (403)!
        Sanctum::actingAs($tier2Dir);
        $this->postJson("/api/v1/estimate-versions/{$ver1Id}/decide", [
            'decision' => 'approved',
        ])->assertForbidden();

        // Tahap 1: Supervisor Tier 1 menyetujui -> tercatat di tier_approvals, TETAPI status versi masih 'sent' (belum final)!
        Sanctum::actingAs($tier1Spv);
        $this->postJson("/api/v1/estimate-versions/{$ver1Id}/decide", [
            'decision' => 'approved',
            'notes' => 'Tahap 1 disetujui Spv Logistik',
        ])->assertOk();

        $this->assertDatabaseHas('estimate_versions', [
            'id' => $ver1Id,
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('work_orders', [
            'id' => $woId,
            'has_approved_estimate' => false,
        ]);

        // Tahap 2: Direktur Tier 2 menyetujui tahap akhir -> BARU versi berstatus 'approved' & WO has_approved_estimate = true!
        Sanctum::actingAs($tier2Dir);
        $resFinal = $this->postJson("/api/v1/estimate-versions/{$ver1Id}/decide", [
            'decision' => 'approved',
            'notes' => 'Tahap 2 final disetujui Direktur Armada',
        ])->assertOk();

        $this->assertCount(2, $resFinal->json('data.estimate.versions.0.tier_approvals'));
        $this->assertDatabaseHas('estimate_versions', [
            'id' => $ver1Id,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('work_orders', [
            'id' => $woId,
            'has_approved_estimate' => true,
        ]);

        // ATURAN #3: Riwayat persetujuan tier tidak dapat diubah
        $tierRow = EstimateTierApproval::withoutGlobalScopes()->where('estimate_version_id', $ver1Id)->firstOrFail();
        $tierImmutable = false;
        try {
            $tierRow->update(['notes' => 'Ubah paksa']);
        } catch (LogicException) {
            $tierImmutable = true;
        }
        $this->assertTrue($tierImmutable);

        // ATURAN #4: Jika estimasi direvisi menjadi V2, V2 mengikuti aturan versi baru (memerlukan persetujuan ulang dari Tahap 1)!
        Sanctum::actingAs($this->saJakartaA);
        $ver2Id = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'send_now' => true,
            'revision_reason' => 'Tambahan penggantian master kopling atas',
            'additional_items' => [
                [
                    'item_type' => 'service',
                    'item_name' => 'Tambahan Stel Booster Kopling',
                    'qty' => 1,
                    'unit_price' => 500000,
                    'tax_rate' => 0,
                ],
            ],
        ])->assertCreated()->json('data.current_version_id');

        // Direktur Tier 2 tidak bisa langsung menyetujui V2 sebelum Tier 1 menyetujui V2!
        Sanctum::actingAs($tier2Dir);
        $this->postJson("/api/v1/estimate-versions/{$ver2Id}/decide", [
            'decision' => 'approved',
        ])->assertForbidden();
    }

    public function test_phase4c_monthly_billing_statement_does_not_duplicate_invoices_and_enforces_division_cost_report_access(): void
    {
        Sanctum::actingAs($this->ownerA);

        $fleetId = $this->postJson('/api/v1/fleet-companies', [
            'code' => 'FLT-STATEMENT',
            'name' => 'PT Trans Statement Bulanan',
            'credit_limit' => 50000000,
            'payment_term_days' => 14,
        ])->assertCreated()->json('data.id');

        $divA = $this->postJson("/api/v1/fleet-companies/{$fleetId}/divisions", [
            'code' => 'DIV-UTARA',
            'name' => 'Divisi Distribusi Utara',
        ])->assertCreated()->json('data.id');

        $divB = $this->postJson("/api/v1/fleet-companies/{$fleetId}/divisions", [
            'code' => 'DIV-SELATAN',
            'name' => 'Divisi Distribusi Selatan',
        ])->assertCreated()->json('data.id');

        [$cust1, $veh1] = $this->createCustomerAndVehicle($this->tenantA, 'B 7701 UTR');
        [$cust2, $veh2] = $this->createCustomerAndVehicle($this->tenantA, 'B 7702 SLT');

        $this->postJson("/api/v1/fleet-companies/{$fleetId}/vehicles", [
            'vehicle_id' => $veh1->id,
            'fleet_division_id' => $divA,
        ])->assertOk();
        $this->postJson("/api/v1/fleet-companies/{$fleetId}/vehicles", [
            'vehicle_id' => $veh2->id,
            'fleet_division_id' => $divB,
        ])->assertOk();

        // Buat PIC khusus Divisi Utara
        $fleetRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'fleet_manager')->firstOrFail();
        $picUtara = User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'fleet_company_id' => $fleetId,
            'name' => 'PIC Divisi Utara',
            'email' => 'pic.utara@statement.id',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $picUtara->roles()->sync([$fleetRole->id]);
        $this->postJson("/api/v1/fleet-companies/{$fleetId}/pics", [
            'user_id' => $picUtara->id,
            'fleet_division_id' => $divA,
            'fleet_role' => 'viewer',
        ])->assertOk();

        // Buat 2 WO & 2 Invoice (masing-masing untuk Divisi Utara Rp 1.200.000 & Divisi Selatan Rp 800.000)
        $inv1Id = $this->createBilledFleetWorkOrder($cust1, $veh1, 700000, 500000);
        $inv2Id = $this->createBilledFleetWorkOrder($cust2, $veh2, 800000, 0);

        // Set inv1 lewat jatuh tempo agar terdeteksi overdue
        Invoice::withoutGlobalScopes()->whereKey($inv1Id)->update([
            'due_date' => now()->subDays(5)->toDateString(),
        ]);

        $invoiceCountBefore = Invoice::withoutGlobalScopes()->where('fleet_company_id', $fleetId)->count();
        $inv1SnapshotBefore = Invoice::withoutGlobalScopes()->findOrFail($inv1Id)->only(['grand_total', 'balance_due', 'status']);

        $periodYm = now()->format('Y-m');

        // 1. Panggil Monthly Billing Statement berulang kali + Ekspor XLSX/PDF -> BUKTIKAN TIDAK menduplikasi/mengubah invoice!
        Sanctum::actingAs($this->ownerA);
        $stmt = $this->getJson("/api/v1/fleet-companies/{$fleetId}/monthly-statement?period_ym={$periodYm}")
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $stmt['summary']['invoices_count']);
        $this->assertEquals(1500000.0, $stmt['summary']['subtotal_services']);
        $this->assertEquals(500000.0, $stmt['summary']['subtotal_parts']);
        $this->assertEquals(2000000.0, $stmt['summary']['grand_total']);
        $this->assertSame(1, $stmt['summary']['overdue_invoices_count']);

        $xlsx = $this->get("/api/v1/fleet-companies/{$fleetId}/monthly-statement/export?period_ym={$periodYm}&format=xlsx");
        $xlsx->assertOk();
        $this->assertSame('PK', substr($xlsx->streamedContent(), 0, 2));

        $pdf = $this->get("/api/v1/fleet-companies/{$fleetId}/monthly-statement/export?period_ym={$periodYm}&format=pdf");
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $pdf->streamedContent());

        $this->assertSame($invoiceCountBefore, Invoice::withoutGlobalScopes()->where('fleet_company_id', $fleetId)->count());
        $this->assertSame($inv1SnapshotBefore, Invoice::withoutGlobalScopes()->findOrFail($inv1Id)->only(['grand_total', 'balance_due', 'status']));

        // 2. Verifikasi Laporan Biaya per Kendaraan & Isolasi Divisi PIC!
        Sanctum::actingAs($picUtara);
        // PIC Divisi Utara mencoba mengakses Divisi Selatan -> DITOLAK (403)!
        $this->getJson("/api/v1/fleet-companies/{$fleetId}/vehicle-costs?fleet_division_id={$divB}")
            ->assertForbidden();

        // PIC Divisi Utara mengakses tanpa parameter divisi -> otomatis hanya melihat kendaraannya di Divisi Utara!
        $costRep = $this->getJson("/api/v1/fleet-companies/{$fleetId}/vehicle-costs")
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $costRep['summary']['vehicles_count']);
        $this->assertSame('B 7701 UTR', $costRep['vehicles'][0]['plate_number']);
        $this->assertEquals(1200000.0, $costRep['vehicles'][0]['total_service_cost']);
    }

    private function createBilledFleetWorkOrder(Customer $cust, Vehicle $veh, float $serviceAmount, float $partAmount): int
    {
        Sanctum::actingAs($this->warehouseJakartaA);
        $part = null;
        if ($partAmount > 0) {
            $part = Sparepart::query()->create([
                'tenant_id' => $this->tenantA->id,
                'sku' => 'PART-FLT-'.random_int(1000, 9999),
                'name' => 'Filter Udara Armada',
                'unit' => 'pcs',
                'cost_price' => $partAmount * 0.6,
                'selling_price' => $partAmount,
                'default_min_stock' => 1,
                'status' => 'active',
            ]);
            $this->postJson('/api/v1/inventory/stock-in', [
                'branch_id' => $this->branchJakarta->id,
                'sparepart_id' => $part->id,
                'qty' => 5,
                'unit_cost' => $partAmount * 0.6,
            ])->assertCreated();
        }

        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 60000,
            'complaint' => 'Servis berkala armada bulanan',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Jasa Servis Berkala Armada',
            'qty' => 1,
            'unit_price' => $serviceAmount,
            'tax_rate' => 0,
        ])->assertCreated();

        if ($part) {
            $this->postJson("/api/v1/work-orders/{$woId}/items", [
                'item_type' => 'sparepart',
                'sparepart_id' => $part->id,
                'qty' => 1,
                'unit_price' => $partAmount,
                'tax_rate' => 0,
            ])->assertCreated();
        }

        $verId = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$verId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => 'PIC Armada',
            'notes' => 'Setuju',
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();

        if ($part) {
            $resId = $this->getJson("/api/v1/work-orders/{$woId}/stock-reservations")->json('data.0.id');
            Sanctum::actingAs($this->warehouseJakartaA);
            $this->postJson("/api/v1/work-orders/{$woId}/stock-consumptions", [
                'stock_reservation_id' => $resId,
                'qty' => 1,
            ])->assertCreated();
        }

        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated()->json('data.id');
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/invoices/{$invId}/approve-credit", [
            'due_date' => now()->addDays(14)->toDateString(),
            'notes' => 'Kredit bulanan armada',
        ])->assertOk();

        return (int) $invId;
    }
}
