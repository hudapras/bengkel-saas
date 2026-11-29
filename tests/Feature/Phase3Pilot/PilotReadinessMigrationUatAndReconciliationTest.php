<?php

namespace Tests\Feature\Phase3Pilot;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\TenantFile;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Pilot\PilotMigrationService;
use App\Services\Pilot\PilotReconciliationService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PilotReadinessMigrationUatAndReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchA1Jakarta;

    private Branch $branchA2Bandung;

    private User $ownerA;

    private User $managerJakartaA;

    private User $saJakartaA;

    private User $mechanicA;

    private User $warehouseJakartaA;

    private User $cashierJakartaA;

    private User $customerUserA;

    private User $fleetManagerA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->managerJakartaA = User::query()->where('email', 'manager@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->mechanicA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
        $this->fleetManagerA = User::query()->where('email', 'fleet@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();

        [$this->branchA1Jakarta, $this->branchA2Bandung] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail(),
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase3_pilot_data_cleaning_dry_run_opening_balance_two_branch_uat_scenarios_and_zero_variance_reconciliation(): void
    {
        Storage::fake('local');
        $migService = app(PilotMigrationService::class);
        $recService = app(PilotReconciliationService::class);

        // =========================================================================
        // 1. DATA CLEANING & DRY-RUN MIGRATION (Menangkap data kotor tanpa menulis DB!)
        // =========================================================================
        $dirtyCustomers = [
            ['customer_code' => 'MIG-C01', 'name' => 'Siti Rahma Pilot', 'phone' => '081277778888', 'branch_code' => 'JKT-SLT'],
            ['customer_code' => 'MIG-C02', 'name' => 'Duplikat Siti', 'phone' => '081277778888', 'branch_code' => 'JKT-SLT'], // Telepon ganda -> manual review!
            ['customer_code' => 'MIG-C03', 'name' => '', 'phone' => '123', 'branch_code' => 'JKT-SLT'], // Nama kosong / telp pendek -> error!
        ];

        $dryRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'customers',
            rows: $dirtyCustomers,
            sourceLabel: 'dirty_customers.csv',
            sourceChecksum: hash('sha256', 'dirty-v1'),
            dryRun: true,
            actor: $this->ownerA,
        );

        $this->assertSame('dry_run', $dryRes['mode']);
        $this->assertSame(1, $dryRes['valid_or_imported_count']);
        $this->assertSame(1, $dryRes['manual_review_count']);
        $this->assertSame(1, $dryRes['error_count']);
        // Pastikan Dry-Run TIDAK menulis ke tabel customers
        $this->assertFalse(Customer::withoutGlobalScopes()->where('phone', '081277778888')->exists());

        // Uji penolakan stok awal negatif & tanpa cabang pada Dry-Run opening_balances
        $dirtyOpening = [
            ['branch_code' => '', 'sku' => 'OLI-5W30-4L', 'physical_qty' => '10'],
            ['branch_code' => 'JKT-SLT', 'sku' => 'OLI-5W30-4L', 'physical_qty' => '-5'],
        ];
        $dirtyObRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'opening_balances',
            rows: $dirtyOpening,
            sourceLabel: 'dirty_ob.csv',
            sourceChecksum: hash('sha256', 'dirty-ob'),
            dryRun: true,
            actor: $this->ownerA,
        );
        $this->assertSame(2, $dirtyObRes['error_count']);

        // =========================================================================
        // 2. COMMIT MIGRASI MASTER, IDEMPOTENSI CHECKSUM, ROLLBACK AMAN & OPENING BALANCE
        // =========================================================================
        // Uji commit + rollback aman pada pemasok uji
        $rollbackSupRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'suppliers',
            rows: [['code' => 'SUP-TEMP', 'name' => 'CV Sementara Rollback', 'phone' => '0219999']],
            sourceLabel: 'temp_sup.csv',
            sourceChecksum: hash('sha256', 'temp-sup-v1'),
            dryRun: false,
            actor: $this->ownerA,
        );
        $this->assertSame(1, $rollbackSupRes['valid_or_imported_count']);

        // Cegah impor ganda berkas yang sama!
        try {
            $migService->executeMigration(
                tenant: $this->tenantA,
                entityType: 'suppliers',
                rows: [['code' => 'SUP-TEMP', 'name' => 'CV Sementara Rollback', 'phone' => '0219999']],
                sourceLabel: 'temp_sup.csv',
                sourceChecksum: hash('sha256', 'temp-sup-v1'),
                dryRun: false,
                actor: $this->ownerA,
            );
            $this->fail('Impor ganda berkas dengan checksum sama seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('source_checksum', $e->errors());
        }

        // Rollback batch pemasok uji
        $rb = $migService->rollbackBatch($rollbackSupRes['batch_uuid']);
        $this->assertSame('rolled_back', $rb['status']);

        // Commit migrasi Pelanggan, Kendaraan, Suku Cadang Baru, & Opening Balance ke Cabang Jakarta (A1) & Bandung (A2)!
        $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'customers',
            rows: [['customer_code' => 'CUST-PILOT-01', 'name' => 'Siti Rahma Pilot', 'phone' => '081277778888', 'branch_code' => 'JKT-SLT']],
            sourceLabel: 'clean_customers.csv',
            sourceChecksum: hash('sha256', 'clean-cust-1'),
            dryRun: false,
            actor: $this->ownerA,
        );

        $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'vehicles',
            rows: [[
                'plate_number' => 'B 8821 PLT',
                'vin' => 'MHKPILOT000882101',
                'brand' => 'Honda',
                'model' => 'Brio Satya',
                'production_year' => '2024',
                'current_odometer' => '12000',
                'vehicle_type' => 'mobil',
                'customer_code' => 'CUST-PILOT-01',
            ]],
            sourceLabel: 'clean_vehicles.csv',
            sourceChecksum: hash('sha256', 'clean-veh-1'),
            dryRun: false,
            actor: $this->ownerA,
        );

        $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'spareparts',
            rows: [[
                'sku' => 'SPK-IRIDIUM-01',
                'barcode' => '8997770001112',
                'name' => 'Busi Iridium Pilot Set',
                'brand' => 'NGK',
                'unit' => 'pcs',
                'cost_price' => '85000',
                'selling_price' => '125000',
                'min_stock' => '4',
            ]],
            sourceLabel: 'clean_parts.csv',
            sourceChecksum: hash('sha256', 'clean-part-1'),
            dryRun: false,
            actor: $this->ownerA,
        );

        // Catat Opening Balance di Cabang A1 (Jakarta: 20 pcs) dan Cabang A2 (Bandung: 10 pcs)
        $obRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'opening_balances',
            rows: [
                ['branch_code' => 'JKT-SLT', 'sku' => 'SPK-IRIDIUM-01', 'physical_qty' => '20', 'unit_cost' => '85000', 'opname_date' => '2026-11-29', 'officer_name' => 'Rudi Gudang'],
                ['branch_code' => 'BDG-UTR', 'sku' => 'SPK-IRIDIUM-01', 'physical_qty' => '10', 'unit_cost' => '85000', 'opname_date' => '2026-11-29', 'officer_name' => 'Dedi Bandung'],
            ],
            sourceLabel: 'clean_opening_balances.csv',
            sourceChecksum: hash('sha256', 'clean-ob-1'),
            dryRun: false,
            actor: $this->ownerA,
        );
        $this->assertSame(2, $obRes['valid_or_imported_count']);

        $partBusi = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'SPK-IRIDIUM-01')->firstOrFail();
        // Pastikan Opening Balance benar-benar tercatat sebagai movement_type = opening_balance!
        $this->assertSame(2, StockMovement::withoutGlobalScopes()->where('sparepart_id', $partBusi->id)->where('movement_type', 'opening_balance')->count());

        // Penyelarasan kartu stok untuk saldo demo awal seeder yang belum memiliki baris opening_balance
        // agar buku besar stok 100% tertelusuri sejak titik nol pada simulasi Pilot
        foreach (BranchInventory::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->get() as $bInv) {
            $hasMv = StockMovement::withoutGlobalScopes()->where('branch_inventory_id', $bInv->id)->exists();
            if (! $hasMv && (float) $bInv->qty_on_hand > 0) {
                StockMovement::withoutGlobalScopes()->create([
                    'tenant_id' => $bInv->tenant_id,
                    'branch_id' => $bInv->branch_id,
                    'branch_inventory_id' => $bInv->id,
                    'sparepart_id' => $bInv->sparepart_id,
                    'movement_number' => 'OB-SEED-'.$bInv->id,
                    'movement_type' => 'opening_balance',
                    'qty_change' => $bInv->qty_on_hand,
                    'reserved_change' => 0,
                    'qty_before' => 0,
                    'qty_after' => $bInv->qty_on_hand,
                    'reserved_before' => 0,
                    'reserved_after' => 0,
                    'unit_cost' => $bInv->average_cost,
                    'performed_by' => $this->ownerA->id,
                    'notes' => 'Opening balance awal pra-pilot',
                    'occurred_at' => now(),
                ]);
            }
        }

        // =========================================================================
        // 3. UAT SKENARIO A, B, C & D LINTAS 2 CABANG + TRANSFER STOK + OPNAME + REKONSILIASI
        // =========================================================================
        $pilotCustomer = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-PILOT-01')->firstOrFail();
        $pilotVehicle = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 8821 PLT')->firstOrFail();

        // Transfer 4 pcs busi dari Jakarta (A1) ke Bandung (A2): saat in_transit stok Jakarta 16, Bandung tetap 10!
        Sanctum::actingAs($this->warehouseJakartaA);
        $trfId = $this->postJson('/api/v1/stock-transfers', [
            'from_branch_id' => $this->branchA1Jakarta->id,
            'to_branch_id' => $this->branchA2Bandung->id,
            'items' => [['sparepart_id' => $partBusi->id, 'qty' => 4]],
        ])->assertCreated()->json('data.id');

        // Owner mengonfirmasi penerimaan di Bandung -> Bandung menjadi 14 pcs!
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/stock-transfers/{$trfId}/receive")->assertOk();

        // Skenario A–C di Cabang Jakarta: Booking -> DP Tunai Rp 100.000 -> Check-in -> WO -> Estimasi -> Pakai 4 Busi -> QC -> Invoice -> Bayar Bertahap -> Handover -> Selesai & Outbox Synced!
        Sanctum::actingAs($this->saJakartaA);
        $bkId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1Jakarta->id,
            'customer_id' => $pilotCustomer->id,
            'vehicle_id' => $pilotVehicle->id,
            'booking_date' => '2026-12-27',
            'booking_time' => '09:00',
            'complaint' => 'Ganti 4 busi iridium & servis ringan',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/bookings/{$bkId}/payments", [
            'payment_method' => 'cash',
            'amount' => 100000,
        ])->assertCreated();

        Sanctum::actingAs($this->saJakartaA);
        $checkinRes = $this->post('/api/v1/checkins', [
            'booking_id' => $bkId,
            'odometer_value' => 12100,
            'fuel_level' => 'half',
            'customer_complaint' => 'Ganti 4 busi iridium & servis ringan',
            'photos' => ['front' => UploadedFile::fake()->create('pilot-front.jpg', 64, 'image/jpeg')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $woJakartaId = $checkinRes->json('data.work_order.id');
        $woJakartaNum = $checkinRes->json('data.work_order.wo_number');

        // Buat juga WO di Cabang Bandung (oleh Owner) untuk membuktikan nomor dokumen antar cabang TIDAK BENTROK!
        Sanctum::actingAs($this->ownerA);
        $woBandungRes = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchA2Bandung->id,
            'customer_id' => $pilotCustomer->id,
            'vehicle_id' => $pilotVehicle->id,
            'odometer' => 12100,
            'complaint' => 'Pengecekan cabang uji Bandung',
        ])->assertCreated();
        $this->assertNotSame($woJakartaNum, $woBandungRes->json('data.wo_number'));
        $this->assertStringContainsString('JKTSLT', $woJakartaNum);
        $this->assertStringContainsString('BDGUTR', $woBandungRes->json('data.wo_number'));

        // Lanjutkan WO Jakarta sampai Selesai
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woJakartaId}/items", [
            'item_type' => 'service',
            'item_name' => 'Jasa Tune Up & Pasang Busi',
            'qty' => 1,
            'unit_price' => 200000,
            'tax_rate' => 11,
        ])->assertCreated();
        $this->postJson("/api/v1/work-orders/{$woJakartaId}/items", [
            'item_type' => 'sparepart',
            'sparepart_id' => $partBusi->id,
            'qty' => 4,
            'tax_rate' => 11,
        ])->assertCreated();

        $estVerId = $this->postJson("/api/v1/work-orders/{$woJakartaId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$estVerId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => 'Siti Rahma Pilot',
            'notes' => 'Disetujui langsung di meja SA',
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$woJakartaId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();

        $resBusiId = $this->getJson("/api/v1/work-orders/{$woJakartaId}/stock-reservations")->json('data.0.id');
        Sanctum::actingAs($this->warehouseJakartaA);
        $this->postJson("/api/v1/work-orders/{$woJakartaId}/stock-consumptions", [
            'stock_reservation_id' => $resBusiId,
            'qty' => 4,
        ])->assertCreated();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woJakartaId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$woJakartaId}/qc", [
            'result' => 'passed',
            'odometer_out' => 12105,
            'items' => [['item_name' => 'Mesin halus & pengapian stabil', 'status' => 'pass']],
        ])->assertCreated();

        // Terbitkan Invoice: (200.000 + 500.000) + PPN 11% (77.000) = Rp 777.000; DP Rp 100.000 -> Sisa Rp 677.000!
        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$woJakartaId}/invoices")->assertCreated()->json('data.id');
        // Bayar bertahap 1 (Tunai Rp 300.000) + Bayar bertahap 2 (Transfer Rp 377.000) -> Lunas!
        $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'cash', 'amount' => 300000])->assertCreated();
        $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'manual_transfer', 'amount' => 377000])->assertCreated();

        $this->postJson("/api/v1/work-orders/{$woJakartaId}/handover", [
            'receiver_name' => 'Siti Rahma Pilot',
            'odometer_out' => 12105,
        ])->assertOk()->assertJsonPath('data.status', WorkOrderStatus::Completed->value);

        // =========================================================================
        // 4. SKENARIO E — PENGUJIAN HAK AKSES & KEAMANAN LINTAS CABANG / TENANT / PERAN
        // =========================================================================
        // - Staf Jakarta mencoba mengakses WO Cabang Bandung -> 403/404!
        Sanctum::actingAs($this->saJakartaA);
        $this->getJson('/api/v1/work-orders/'.$woBandungRes->json('data.id'))->assertStatus(404);

        // - Mekanik mencoba melakukan fungsi kasir (terbitkan/bayar invoice) -> 403!
        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'cash', 'amount' => 10000])->assertForbidden();

        // - Pengguna Tenant B mencoba membuka berkas privat milik Tenant A -> 403!
        $fileUuidA = TenantFile::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->value('uuid');
        $this->assertNotEmpty($fileUuidA);
        $this->actingAs($this->ownerB)->get("/tenant-files/{$fileUuidA}")->assertForbidden();

        // =========================================================================
        // 5. GERBANG UTAMA KELULUSAN PILOT: REKONSILIASI STOK & INVOICE + CLI READINESS
        // =========================================================================
        $stockRec = $recService->reconcileStock($this->tenantA->id);
        $this->assertSame('PASS', $stockRec['status']);
        $this->assertSame(0, $stockRec['discrepancy_count']);

        $invRec = $recService->reconcileInvoices($this->tenantA->id);
        $this->assertSame('PASS', $invRec['status']);
        $this->assertSame(0, $invRec['unbalanced_count']);
        $this->assertEquals(777000, $invRec['totals']['grand_total']);
        $this->assertEquals(100000, $invRec['totals']['dp_allocated_total']);
        $this->assertEquals(300000, $invRec['totals']['cash_paid_total']);
        $this->assertEquals(377000, $invRec['totals']['non_cash_paid_total']);
        $this->assertEquals(0, $invRec['totals']['receivables_total']);

        // Verifikasi eksekusi langsung Artisan CLI pilot:reconcile & pilot:readiness-audit -> exit code 0!
        $this->assertSame(0, Artisan::call('pilot:reconcile', ['tenant' => 'bengkel-maju-jaya-demo']));
        $this->assertSame(0, Artisan::call('pilot:readiness-audit', ['tenant' => 'bengkel-maju-jaya-demo']));
        $this->assertSame(0, Artisan::call('pilot:backup', ['--tenant' => 'bengkel-maju-jaya-demo']));
        $this->assertSame(0, Artisan::call('pilot:migrate', [
            'tenant' => 'bengkel-maju-jaya-demo',
            'entity' => 'suppliers',
            'file' => storage_path('app/pilot_samples/01_suppliers.csv'),
            '--dry-run' => true,
        ]));
        $this->assertSame(1, DB::table('pilot_migration_batches')->where('status', 'rolled_back')->count());

        // Verifikasi 11 Indikator Monitoring Pilot pada API & Web serta Masking Data Sensitif
        $masked = $recService->maskSensitiveArray([
            'email' => 'owner@majujaya.demo.test',
            'password' => 'SecretPass123!',
            'nested' => ['webhook_secret' => 'wh-sec-01', 'otp_code' => '881234', 'note' => 'aman'],
        ]);
        $this->assertSame('[REDACTED]', $masked['password']);
        $this->assertSame('[REDACTED]', $masked['nested']['webhook_secret']);
        $this->assertSame('[REDACTED]', $masked['nested']['otp_code']);
        $this->assertSame('aman', $masked['nested']['note']);

        Sanctum::actingAs($this->ownerA);
        $monRes = $this->getJson('/api/v1/pilot/monitoring')->assertOk()->json('data.indicators');
        $this->assertSame(0, $monRes['stock_ledger_discrepancies_count']);
        $this->assertSame(0, $monRes['unbalanced_invoices_count']);
        $this->assertGreaterThanOrEqual(1, $monRes['service_history_synced_count']);

        $this->actingAs($this->ownerA)->get('/integrations')
            ->assertOk()
            ->assertSeeText('Pusat Pemantauan Operasional Pilot')
            ->assertSeeText('Selisih Stok: 0')
            ->assertSeeText('Invoice Tidak Seimbang: 0');
    }
}
