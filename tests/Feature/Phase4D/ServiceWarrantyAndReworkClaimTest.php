<?php

namespace Tests\Feature\Phase4D;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Role;
use App\Models\ServiceWarranty;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceWarrantyAndReworkClaimTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakarta;

    private User $ownerA;

    private User $saJakartaA;

    private User $warehouseJakartaA;

    private User $cashierJakartaA;

    private User $mechanicJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->mechanicJakartaA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();

        $this->branchJakarta = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase4d_warranty_policy_claim_validation_mandatory_rejection_reason_and_rework_wo_without_double_revenue(): void
    {
        // 1. ATURAN #1: Kebijakan awal tidak mengarang syarat hukum yang belum disetujui (coverage_terms === null)
        Sanctum::actingAs($this->ownerA);
        $initialPolicy = $this->getJson('/api/v1/warranty-settings')->assertOk()->json('data');
        $this->assertNull($initialPolicy['coverage_terms']);

        // Owner mengonfigurasi kebijakan resmi (30 hari / 1.500 km)
        $this->putJson('/api/v1/warranty-settings', [
            'is_enabled' => true,
            'default_duration_days' => 30,
            'default_km_limit' => 1500,
            'coverage_terms' => 'Garansi pengerjaan jasa & suku cadang yang dipasang di cabang resmi.',
            'auto_issue_on_wo_complete' => true,
        ])->assertOk();

        // Siapkan pelanggan & akun portal pelanggan
        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('customer_id', $cust->id)->firstOrFail();
        $custRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'customer')->firstOrFail();
        $customerUser = User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'customer_id' => $cust->id,
            'name' => $cust->name,
            'email' => 'pelanggan.garansi@demo.test',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $customerUser->roles()->sync([$custRole->id]);

        $part = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail();

        // 2. Buat & selesaikan WO asal senilai Rp 950.000 pada odometer 40.000 km -> garansi otomatis terbit (maks 41.500 km)
        Sanctum::actingAs($this->saJakartaA);
        $originWoId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 40000,
            'complaint' => 'Servis rem & ganti oli garansi',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$originWoId}/items", [
            'item_type' => 'service',
            'item_name' => 'Jasa Kalibrasi Kaliper Rem',
            'qty' => 1,
            'unit_price' => 950000,
            'tax_rate' => 0,
        ])->assertCreated();

        $verId = $this->postJson("/api/v1/work-orders/{$originWoId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$verId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => $cust->name,
            'notes' => 'Setuju',
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$originWoId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$originWoId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$originWoId}/qc", [
            'result' => 'passed',
            'items' => [['item_name' => 'Uji Rem', 'status' => 'pass']],
        ])->assertCreated();

        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$originWoId}/invoices")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$invId}/payments", [
            'payment_method' => 'cash',
            'amount' => 950000,
            'idempotency_key' => 'IDEM-WRN-ORIGIN-001',
        ])->assertCreated();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$originWoId}/handover", [
            'receiver_name' => $cust->name,
            'odometer_out' => 40000,
        ])->assertOk();

        $warranty = ServiceWarranty::withoutGlobalScopes()->where('work_order_id', $originWoId)->firstOrFail();
        $this->assertSame(41500, $warranty->max_odometer);

        // 3. Validasi batas kilometer: klaim di odometer 42.000 km (> 41.500 km) WAJIB DITOLAK (422)
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/warranties/{$warranty->id}/claims", [
            'customer_complaint' => 'Rem bunyi kembali',
            'claimed_odometer' => 42000,
        ])->assertStatus(422);

        // Klaim pertama di odometer 40.300 km -> Ditolak TANPA alasan wajib gagal (422), dengan alasan berhasil!
        $claimRejectedId = $this->postJson("/api/v1/warranties/{$warranty->id}/claims", [
            'customer_complaint' => 'Bemper lecet karena parkir sendiri',
            'claimed_odometer' => 40300,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->ownerA);
        // ATURAN #2: Penolakan tanpa alasan wajib gagal!
        $this->postJson("/api/v1/warranty-claims/{$claimRejectedId}/decide", [
            'decision' => 'rejected',
            'rejection_reason' => '',
        ])->assertStatus(422);

        $this->postJson("/api/v1/warranty-claims/{$claimRejectedId}/decide", [
            'decision' => 'rejected',
            'rejection_reason' => 'Kerusakan eksterior akibat benturan luar tidak termasuk cakupan garansi servis rem.',
        ])->assertOk();

        // 4. Klaim kedua yang valid -> Inspeksi -> Disetujui -> Buat Rework WO!
        Sanctum::actingAs($customerUser);
        $claimValidId = $this->postJson("/api/v1/warranties/{$warranty->id}/claims", [
            'customer_complaint' => 'Kaliper rem depan sedikit bergetar saat pengereman',
            'claimed_odometer' => 40500,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/warranty-claims/{$claimValidId}/inspect", [
            'inspection_notes' => 'Pin kaliper membutuhkan pelumasan ulang & seal kit garansi.',
        ])->assertOk();

        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/warranty-claims/{$claimValidId}/decide", [
            'decision' => 'approved',
        ])->assertOk();

        $revenueBeforeRework = (float) $this->getJson('/api/v1/reports/summary')->json('data.revenue_summary.total_invoiced_sales');

        Sanctum::actingAs($this->saJakartaA);
        $reworkWo = $this->postJson("/api/v1/warranty-claims/{$claimValidId}/rework-work-order", [
            'rework_items' => [
                [
                    'item_type' => 'service',
                    'item_name' => 'Rework Kalibrasi Kaliper Garansi',
                    'qty' => 1,
                    'internal_cost' => 125000,
                ],
                [
                    'item_type' => 'sparepart',
                    'sparepart_id' => $part->id,
                    'qty' => 1,
                ],
            ],
        ])->assertCreated()->json('data');

        $reworkWoId = $reworkWo['id'];
        // ATURAN #3: Terhubung ke WO asal!
        $this->assertSame($originWoId, $reworkWo['origin_work_order_id']);
        $this->assertTrue((bool) $reworkWo['is_warranty_rework']);
        // Beban internal tercatat (125.000 jasa internal + 310.000 HPP oli = Rp 435.000), beban pelanggan = Rp 0!
        $this->assertEquals(435000.0, (float) $reworkWo['internal_rework_cost']);

        // ATURAN #5: Mencoba menerbitkan invoice Rp 0 dari rework murni ditolak agar tidak menggandakan dokumen penjualan
        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/work-orders/{$reworkWoId}/invoices")->assertStatus(422);

        // Selesaikan konsumsi stok, QC, & serah terima Rework WO
        $resId = $this->getJson("/api/v1/work-orders/{$reworkWoId}/stock-reservations")->json('data.0.id');
        Sanctum::actingAs($this->warehouseJakartaA);
        $this->postJson("/api/v1/work-orders/{$reworkWoId}/stock-consumptions", [
            'stock_reservation_id' => $resId,
            'qty' => 1,
        ])->assertCreated();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$reworkWoId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$reworkWoId}/qc", [
            'result' => 'passed',
            'items' => [['item_name' => 'Uji Jalan Rework Rem', 'status' => 'pass']],
        ])->assertCreated();
        $this->postJson("/api/v1/work-orders/{$reworkWoId}/handover", [
            'receiver_name' => $cust->name,
            'odometer_out' => 40505,
        ])->assertOk();

        // Pastikan klaim menjadi 'resolved', beban rework tercatat terpisah, dan pendapatan penjualan TIDAK BERTAMBAH GANDA!
        $this->assertDatabaseHas('warranty_claims', [
            'id' => $claimValidId,
            'status' => 'resolved',
            'internal_rework_cost' => 435000.00,
        ]);

        Sanctum::actingAs($this->ownerA);
        $revenueAfterRework = (float) $this->getJson('/api/v1/reports/summary')->json('data.revenue_summary.total_invoiced_sales');
        $this->assertEquals($revenueBeforeRework, $revenueAfterRework);

        $wSummary = $this->getJson('/api/v1/warranties/summary')->assertOk()->json('data');
        $this->assertEquals(435000.0, (float) $wSummary['total_internal_rework_cost']);
    }
}
