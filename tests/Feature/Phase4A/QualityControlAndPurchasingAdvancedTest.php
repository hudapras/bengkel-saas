<?php

namespace Tests\Feature\Phase4A;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\MechanicAssignment;
use App\Models\QualityControl;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\TenantVehicleType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkshopNotification;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QualityControlAndPurchasingAdvancedTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakarta;

    private Branch $branchBandung;

    private User $ownerA;

    private User $saJakartaA;

    private User $mechanicJakartaA;

    private User $warehouseJakartaA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->mechanicJakartaA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();

        [$this->branchJakarta, $this->branchBandung] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail(),
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase4a_configurable_qc_checklist_photo_rework_loop_and_historical_immutability(): void
    {
        Storage::fake('local');

        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_id', $cust->id)->firstOrFail();
        $tvt = TenantVehicleType::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->where('vehicle_type_id', $veh->vehicle_type_id)
            ->firstOrFail();

        // 1. Konfigurasi checklist QC khusus untuk jenis kendaraan ini
        Sanctum::actingAs($this->ownerA);
        $this->putJson("/api/v1/vehicle-types/{$tvt->id}/settings", [
            'service_interval_km' => 10000,
            'service_interval_months' => 6,
            'qc_required' => true,
            'qc_checklist_config' => [
                'Pemeriksaan Torsi Roda 110 Nm',
                'Uji Kebocoran Sistem Pendingin',
            ],
        ])->assertOk()->assertJsonPath('data.qc_required', true);

        // 2. Buat WO, setujui estimasi, tugaskan mekanik, dan masuk ke QC
        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 30000,
            'complaint' => 'Servis kaki-kaki & radiator',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Jasa Servis Kaki-Kaki',
            'qty' => 1,
            'unit_price' => 350000,
            'tax_rate' => 11,
        ])->assertCreated();

        $estVerId = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$estVerId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => $cust->name,
            'notes' => 'Setuju dikerjakan',
        ])->assertOk();

        $approvedTotalBeforeQc = (float) Estimate::withoutGlobalScopes()->where('work_order_id', $woId)->firstOrFail()->versions()->firstOrFail()->grand_total;

        $asgId = $this->postJson("/api/v1/work-orders/{$woId}/mechanic-assignments", [
            'mechanic_id' => $this->mechanicJakartaA->id,
            'assignment_role' => 'lead',
            'estimated_minutes' => 45,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();

        // Dilarang lompat ke Siap Diambil sebelum QC lulus!
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::ReadyForPickup->value])->assertStatus(422);

        // Selesaikan tugas mekanik lalu pindah ke QC
        Sanctum::actingAs($this->mechanicJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/mechanic-logs", [
            'mechanic_assignment_id' => $asgId,
            'log_type' => 'start',
        ])->assertCreated();
        $this->postJson("/api/v1/work-orders/{$woId}/mechanic-logs", [
            'mechanic_assignment_id' => $asgId,
            'log_type' => 'complete',
            'duration_minutes' => 40,
        ])->assertCreated();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();

        // Pastikan endpoint QC mengembalikan template terkonfigurasi
        $this->getJson("/api/v1/work-orders/{$woId}/qc")
            ->assertOk()
            ->assertJsonPath('data.checklist_template.0', 'Pemeriksaan Torsi Roda 110 Nm');

        // 3. Siklus QC #1 GAGAL disertai foto -> WO kembali ke InProgress, Mekanik menerima tugas Rework & notifikasi!
        $qc1 = $this->post("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'failed_rework',
            'road_test_done' => 1,
            'odometer_out' => 30004,
            'notes' => 'Baut klem selang radiator atas masih rembes halus',
            'photo' => UploadedFile::fake()->createWithContent('qc-fail.jpg', 'QC-FAIL-PHOTO'),
            'items' => [
                ['item_name' => 'Pemeriksaan Torsi Roda 110 Nm', 'status' => 'pass'],
                ['item_name' => 'Uji Kebocoran Sistem Pendingin', 'status' => 'fail', 'notes' => 'Rembes klem atas'],
            ],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');

        $this->assertSame(1, $qc1['attempt_number']);
        $this->assertNotEmpty($qc1['photo_tenant_file_id']);

        $asgAfterRework = MechanicAssignment::withoutGlobalScopes()->findOrFail($asgId);
        $this->assertSame('assigned', $asgAfterRework->status);
        $this->assertSame(1, $asgAfterRework->rework_count);
        $this->assertStringContainsString('rembes halus', (string) $asgAfterRework->rework_notes);

        $this->assertTrue(
            WorkshopNotification::withoutGlobalScopes()
                ->where('recipient_user_id', $this->mechanicJakartaA->id)
                ->where('event_type', 'qc_rework_assigned')
                ->exists()
        );

        // Pastikan API /mechanic-tasks untuk Flutter menampilkan rework_count & rework_notes
        Sanctum::actingAs($this->mechanicJakartaA);
        $this->getJson('/api/v1/mechanic-tasks')
            ->assertOk()
            ->assertJsonPath('data.0.rework_count', 1);

        // 4. Ubah konfigurasi checklist jenis kendaraan -> BUKTIKAN snapshot historis QC #1 TIDAK BERUBAH!
        Sanctum::actingAs($this->ownerA);
        $this->putJson("/api/v1/vehicle-types/{$tvt->id}/settings", [
            'service_interval_km' => 10000,
            'service_interval_months' => 6,
            'qc_required' => true,
            'qc_checklist_config' => ['Item Baru Setelah Perubahan Template'],
        ])->assertOk();

        $qc1Fresh = QualityControl::withoutGlobalScopes()->findOrFail($qc1['id']);
        $this->assertSame('Pemeriksaan Torsi Roda 110 Nm', $qc1Fresh->checklist_template_snapshot[0]);

        // 5. Setelah mekanik memperbaiki, lakukan QC #2 -> LULUS -> otomatis ReadyForPickup & riwayat QC #1 + #2 tetap utuh!
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();
        $qc2 = $this->postJson("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'passed',
            'road_test_done' => true,
            'odometer_out' => 30007,
            'notes' => 'Klem telah dikencangkan, kering sempurna.',
            'items' => [
                ['item_name' => 'Item Baru Setelah Perubahan Template', 'status' => 'pass'],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame(2, $qc2['attempt_number']);
        $this->assertSame(2, QualityControl::withoutGlobalScopes()->where('work_order_id', $woId)->count());

        // Pastikan estimasi yang telah disetujui TIDAK berubah sedikit pun oleh proses QC!
        $approvedTotalAfterQc = (float) Estimate::withoutGlobalScopes()->where('work_order_id', $woId)->firstOrFail()->versions()->firstOrFail()->grand_total;
        $this->assertEquals($approvedTotalBeforeQc, $approvedTotalAfterQc);
    }

    public function test_phase4a_purchasing_lifecycle_partial_damaged_grn_idempotency_return_and_min_stock_alerts(): void
    {
        Storage::fake('local');

        $part = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $invBefore = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchJakarta->id)
            ->where('sparepart_id', $part->id)
            ->firstOrFail();
        $initialQty = (float) $invBefore->qty_on_hand;

        // 1. Buat pemasok, uji nonaktif (ditolak saat PO), lalu aktifkan kembali
        Sanctum::actingAs($this->warehouseJakartaA);
        $supId = $this->postJson('/api/v1/suppliers', [
            'code' => 'SUP-4A-01',
            'name' => 'PT Mitra Suku Cadang Presisi',
            'contact_person' => 'Ibu Ratna',
            'phone' => '0217788990',
            'email' => 'order@mitrapresisi.co.id',
            'address' => 'Kawasan Industri Pulogadung',
            'notes' => 'Distributor resmi',
            'is_active' => false,
        ])->assertCreated()->json('data.id');

        // Pemasok nonaktif ditolak membuat PO
        $this->postJson('/api/v1/purchase-orders', [
            'branch_id' => $this->branchJakarta->id,
            'supplier_id' => $supId,
            'items' => [['sparepart_id' => $part->id, 'qty_ordered' => 10, 'unit_cost' => 300000]],
        ])->assertStatus(422);

        $this->putJson("/api/v1/suppliers/{$supId}", ['is_active' => true])->assertOk();

        // 2. Buat PO berstatus draft -> pastikan stok TIDAK bertambah!
        $poRes = $this->postJson('/api/v1/purchase-orders', [
            'branch_id' => $this->branchJakarta->id,
            'supplier_id' => $supId,
            'status' => 'draft',
            'discount_amount' => 50000,
            'tax_rate' => 11,
            'items' => [['sparepart_id' => $part->id, 'qty_ordered' => 10, 'unit_cost' => 300000]],
        ])->assertCreated()->json('data');

        $poId = $poRes['id'];
        $poItemId = $poRes['items'][0]['id'];
        $this->assertEquals($initialQty, (float) $invBefore->fresh()->qty_on_hand);

        // Draft PO belum boleh menerima barang (GRN ditolak!)
        $this->postJson("/api/v1/purchase-orders/{$poId}/receive", [
            'items' => [['purchase_order_item_id' => $poItemId, 'qty_received' => 5]],
        ])->assertStatus(422);

        // Transisi PO: draft -> submitted -> approved -> ordered
        $this->postJson("/api/v1/purchase-orders/{$poId}/transition", ['status' => 'submitted'])->assertOk();
        $this->postJson("/api/v1/purchase-orders/{$poId}/transition", ['status' => 'approved'])->assertOk();
        $this->postJson("/api/v1/purchase-orders/{$poId}/transition", ['status' => 'ordered'])->assertOk();

        // 3. Penerimaan Sebagian (GRN #1) dengan Idempotency-Key + lampiran + barang rusak (6 baik, 2 rusak, 2 kurang):
        // Stok HANYA bertambah +6 (BUKAN +10 atau +8)!
        $grnPayload = [
            'idempotency_key' => 'GRN-IDEM-4A-001',
            'delivery_note_number' => 'SJ-MITRA-001',
            'attachment' => UploadedFile::fake()->createWithContent('surat-jalan.pdf', '%PDF-1.4 SURAT JALAN'),
            'items' => [[
                'purchase_order_item_id' => $poItemId,
                'qty_received' => 6,
                'qty_damaged' => 2,
                'qty_short' => 2,
                'unit_cost' => 300000,
                'condition_notes' => '2 botol penyok segel terbuka',
            ]],
        ];

        $grn1 = $this->post("/api/v1/purchase-orders/{$poId}/receive", $grnPayload, ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data');

        // Kirim ulang dengan Idempotency-Key sama -> TIDAK diproses dua kali!
        $grnDup = $this->postJson("/api/v1/purchase-orders/{$poId}/receive", [
            'idempotency_key' => 'GRN-IDEM-4A-001',
            'items' => [['purchase_order_item_id' => $poItemId, 'qty_received' => 6]],
        ])->assertCreated()->json('data');

        $this->assertSame($grn1['id'], $grnDup['id']);
        $this->assertEquals($initialQty + 6.0, (float) $invBefore->fresh()->qty_on_hand);
        $this->assertSame('partially_received', $grn1['purchase_order']['status']);

        // 4. Koreksi historis: Retur 1 botol ke pemasok -> menghasilkan StockMovement purchase_return!
        $grnItemId = $grn1['items'][0]['id'];
        $this->postJson("/api/v1/goods-receipt-items/{$grnItemId}/return", [
            'qty' => 1,
            'reason' => 'Ditemukan cacat produksi saat sortir rak',
        ])->assertOk();

        $this->assertEquals($initialQty + 5.0, (float) $invBefore->fresh()->qty_on_hand);
        $this->assertTrue(
            StockMovement::withoutGlobalScopes()
                ->where('branch_id', $this->branchJakarta->id)
                ->where('sparepart_id', $part->id)
                ->where('movement_type', 'purchase_return')
                ->exists()
        );

        // 5. Riwayat transaksi pada pemasok & Minimum Stock Alert (tanpa auto-PO!)
        $this->getJson("/api/v1/suppliers/{$supId}")
            ->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1);

        // Set min_stock cabang tinggi agar memicu Minimum Stock Alert + notifikasi gudang
        $targetMin = $initialQty + 50.0;
        $this->putJson('/api/v1/inventory/min-stock', [
            'branch_id' => $this->branchJakarta->id,
            'sparepart_id' => $part->id,
            'min_stock' => $targetMin,
        ])->assertOk();

        $alerts = $this->getJson('/api/v1/inventory/low-stock-alerts?branch_id='.$this->branchJakarta->id.'&notify_staff=1')
            ->assertOk()
            ->json('data');

        $this->assertGreaterThanOrEqual(1, $alerts['total_alerts']);
        $this->assertGreaterThanOrEqual(1, $alerts['notifications_created']);
        $this->assertStringContainsString('/purchasing?', $alerts['items'][0]['create_po_url']);

        // Isolasi Tenant B: tidak dapat melihat pemasok atau PO Tenant A
        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/v1/suppliers/{$supId}")->assertNotFound();
        $this->getJson("/api/v1/purchase-orders/{$poId}")->assertNotFound();
    }
}
