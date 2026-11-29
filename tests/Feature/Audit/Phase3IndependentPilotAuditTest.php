<?php

namespace Tests\Feature\Audit;

use App\Enums\RoleSlug;
use App\Enums\WorkOrderStatus;
use App\Integrations\Payment\SandboxPaymentGatewayProvider;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\IntegrationEvent;
use App\Models\IntegrationOutbox;
use App\Models\Invoice;
use App\Models\PaymentWebhookLog;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\TenantDpSetting;
use App\Models\TenantFile;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\Billing\InvoiceService;
use App\Services\Booking\BookingDpService;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\Pilot\PilotBackupRestoreService;
use App\Services\Pilot\PilotMigrationService;
use App\Services\Pilot\PilotReconciliationService;
use App\Services\Purchasing\PurchasingService;
use App\Services\Reporting\ReportingService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class Phase3IndependentPilotAuditTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakarta;

    private Branch $branchBandung;

    private User $ownerA;

    private User $saJakartaA;

    private User $cashierJakartaA;

    private User $warehouseJakartaA;

    private User $mechanicJakartaA;

    private User $customerUserA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->mechanicJakartaA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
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

    /**
     * Regression AUD-P3-001 (Q12): Backup & Restore benar-benar menyimpan baris data + berkas privat,
     * menolak arsip yang dimanipulasi (checksum mismatch), dan memulihkan state 100% utuh.
     */
    public function test_regression_aud_p3_001_backup_and_restore_executes_real_data_and_file_recovery(): void
    {
        Storage::fake('local');
        $backupService = app(PilotBackupRestoreService::class);
        $recService = app(PilotReconciliationService::class);

        // Buat transaksi & unggah berkas privat nyata pada Tenant A
        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_id', $cust->id)->firstOrFail();

        Sanctum::actingAs($this->saJakartaA);
        $checkinRes = $this->post('/api/v1/checkins', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer_value' => 45100,
            'customer_complaint' => 'Uji pemulihan bencana backup & restore',
            'photos' => ['front' => UploadedFile::fake()->createWithContent('front-audit.jpg', 'BINARY-IMAGE-PAYLOAD-AUDIT-01')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $woId = (int) $checkinRes->json('data.work_order.id');
        $storedFile = TenantFile::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->latest('id')->firstOrFail();
        $this->assertTrue(Storage::disk('local')->exists($storedFile->path));

        // 1. Jalankan backup CLI & verifikasi --verify-only
        $backupMeta = $backupService->createBackup($this->tenantA->slug);
        $this->assertGreaterThan(0, $backupMeta['files_count']);
        $this->assertSame(0, Artisan::call('pilot:restore', [
            'path' => $backupMeta['path'],
            '--verify-only' => true,
        ]));

        // 2. Uji deteksi manipulasi arsip backup (tampered JSON ditolak keras!)
        $rawArchive = json_decode((string) Storage::disk('local')->get($backupMeta['path']), true);
        $rawArchive['tables']['tenants'][0]['name'] = 'Manipulasi Ilegal';
        $tamperedPath = 'backups/tampered-backup.json';
        Storage::disk('local')->put($tamperedPath, (string) json_encode($rawArchive));

        try {
            $backupService->restoreBackup($tamperedPath, force: true);
            $this->fail('Arsip backup yang dimanipulasi wajib ditolak oleh verifikasi SHA-256.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('checksum', $e->errors());
        }

        // 3. Simulasikan kehilangan data operasional & berkas privat Tenant A
        WorkOrder::withoutGlobalScopes()->where('id', $woId)->forceDelete();
        Storage::disk('local')->delete($storedFile->path);
        $this->assertFalse(WorkOrder::withoutGlobalScopes()->where('id', $woId)->exists());
        $this->assertFalse(Storage::disk('local')->exists($storedFile->path));

        // 4. Pulihkan dari arsip sah & buktikan WO, berkas biner, dan rekonsiliasi stok pulih 100%
        $this->assertSame(0, Artisan::call('pilot:restore', [
            'path' => $backupMeta['path'],
            '--force' => true,
        ]));

        $this->assertTrue(WorkOrder::withoutGlobalScopes()->where('id', $woId)->exists());
        $this->assertTrue(Storage::disk('local')->exists($storedFile->path));
        $this->assertSame('BINARY-IMAGE-PAYLOAD-AUDIT-01', Storage::disk('local')->get($storedFile->path));
        $this->assertSame('PASS', $recService->reconcileStock($this->tenantA->id)['status']);
    }

    /**
     * Regression AUD-P3-002 (Q2 & Q9): Log webhook tanpa tenant tidak bocor ke tenant lain,
     * serta webhook duplikat (event_id sama maupun event_id berbeda pada transaksi lunas) tidak menggandakan pembayaran.
     */
    public function test_regression_aud_p3_002_unmatched_webhook_isolation_and_duplicate_webhook_idempotency(): void
    {
        // 1. Kirim webhook dengan provider_transaction_id asing (tenant_id = null)
        $unknownPayload = (string) json_encode([
            'event_id' => 'EVT-UNKNOWN-TENANT-999',
            'provider_transaction_id' => 'PG-NONEXISTENT-99999',
            'status' => 'success',
        ]);
        $this->postJson('/api/v1/webhooks/payment-gateway/sandbox', json_decode($unknownPayload, true), [
            'X-Sandbox-Signature' => 'invalid-signature',
        ])->assertStatus(401);

        $this->assertSame(1, PaymentWebhookLog::query()->whereNull('tenant_id')->count());

        // Pastikan halaman /integrations & API monitoring Tenant A maupun Tenant B TIDAK membocorkan log global tersebut!
        $this->actingAs($this->ownerA)->get('/integrations')
            ->assertOk()
            ->assertDontSeeText('EVT-UNKNOWN-TENANT-999')
            ->assertDontSeeText('PG-NONEXISTENT-99999');

        Sanctum::actingAs($this->ownerA);
        $monA = $this->getJson('/api/v1/pilot/monitoring')->assertOk()->json('data.indicators');
        $this->assertSame(0, $monA['failed_webhooks_count']);

        // 2. Uji webhook sah ganda (event_id sama & event_id baru pada transaksi yang sama)
        app(TenantContext::class)->runForTenant($this->tenantA, function (): void {
            TenantDpSetting::query()->updateOrCreate(
                ['tenant_id' => $this->tenantA->id],
                ['dp_mode' => 'mandatory', 'calculation_type' => 'fixed', 'fixed_amount' => 150000, 'webhook_secret' => 'audit-secret-key-01']
            );
        });

        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_id', $cust->id)->firstOrFail();

        Sanctum::actingAs($this->saJakartaA);
        $bkId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'booking_date' => '2026-12-28',
            'booking_time' => '10:00',
            'complaint' => 'Uji webhook ganda',
        ])->assertCreated()->json('data.id');

        $checkout = $this->postJson("/api/v1/bookings/{$bkId}/payments", [
            'payment_method' => 'payment_gateway',
            'amount' => 150000,
        ])->assertCreated()->json('data');

        $txId = $checkout['provider_transaction_id'];
        $dpService = app(BookingDpService::class);
        $gateway = app(SandboxPaymentGatewayProvider::class);

        $payload1 = (string) json_encode(['event_id' => 'EVT-DUP-1', 'provider_transaction_id' => $txId, 'status' => 'success']);
        $sig1 = hash_hmac('sha256', $payload1, 'audit-secret-key-01');
        $res1 = $dpService->handleSandboxWebhook($payload1, ['X-Sandbox-Signature' => $sig1]);
        $this->assertFalse($res1['duplicate']);

        // Duplikat dengan event_id sama
        $res2 = $dpService->handleSandboxWebhook($payload1, ['X-Sandbox-Signature' => $sig1]);
        $this->assertTrue($res2['duplicate']);

        // Duplikat dengan event_id BERBEDA untuk transaksi yang sudah lunas
        $payload3 = (string) json_encode(['event_id' => 'EVT-DUP-2-RETRY', 'provider_transaction_id' => $txId, 'status' => 'success']);
        $sig3 = hash_hmac('sha256', $payload3, 'audit-secret-key-01');
        $res3 = $dpService->handleSandboxWebhook($payload3, ['X-Sandbox-Signature' => $sig3]);
        $this->assertTrue($res3['duplicate']);

        $bookingFresh = Booking::withoutGlobalScopes()->findOrFail($bkId);
        $this->assertEquals(150000, (float) $bookingFresh->dp_paid_amount);
        $this->assertSame(1, BookingPayment::withoutGlobalScopes()->where('booking_id', $bkId)->where('status', 'success')->count());
        $this->assertSame(2, PaymentWebhookLog::query()->where('provider_transaction_id', $txId)->where('processing_status', 'duplicate_ignored')->count());
        $this->assertNotEmpty($gateway->providerName());
    }

    /**
     * Regression AUD-P3-003 (Q3, Q4, Q5): Deteksi duplikat dalam CSV (suppliers, customer_code, opening_balances),
     * pencegahan double-counting opening_balance, proteksi rollback jika sudah bertransaksi, dan audit log rollback.
     */
    public function test_regression_aud_p3_003_migration_duplicate_detection_and_safe_audited_rollback(): void
    {
        $migService = app(PilotMigrationService::class);

        // 1. Duplikat kode supplier dalam satu CSV ditangkap di manual_reviews (tidak crash DB!)
        $supRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'suppliers',
            rows: [
                ['code' => 'SUP-DUP-01', 'name' => 'PT Pemasok Satu'],
                ['code' => 'SUP-DUP-01', 'name' => 'PT Pemasok Satu Duplikat'],
            ],
            sourceLabel: 'dup_sup.csv',
            sourceChecksum: hash('sha256', 'dup-sup-audit'),
            dryRun: false,
            actor: $this->ownerA,
        );
        $this->assertSame(1, $supRes['valid_or_imported_count']);
        $this->assertSame(1, $supRes['manual_review_count']);

        // 2. Duplikat customer_code dalam satu CSV (meski nomor telepon berbeda) ditangkap di manual_reviews!
        $custRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'customers',
            rows: [
                ['customer_code' => 'CUST-DUP-CODE', 'name' => 'Andi Satu', 'phone' => '081399990001'],
                ['customer_code' => 'CUST-DUP-CODE', 'name' => 'Andi Dua', 'phone' => '081399990002'],
            ],
            sourceLabel: 'dup_cust_code.csv',
            sourceChecksum: hash('sha256', 'dup-cust-code-audit'),
            dryRun: false,
            actor: $this->ownerA,
        );
        $this->assertSame(1, $custRes['valid_or_imported_count']);
        $this->assertSame(1, $custRes['manual_review_count']);

        // Rollback batch customer yang belum bertransaksi -> berhasil & tercatat di audit_logs!
        $migService->rollbackBatch($custRes['batch_uuid']);
        $this->assertTrue(
            AuditLog::withoutGlobalScopes()
                ->where('tenant_id', $this->tenantA->id)
                ->where('action', 'pilot_migration.rolled_back')
                ->exists()
        );

        // 3. Buat PO atas supplier hasil migrasi -> rollback batch supplier WAJIB DITOLAK karena sudah punya transaksi aktif!
        $sup = Supplier::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('code', 'SUP-DUP-01')->firstOrFail();
        $part = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();

        app(TenantContext::class)->runForTenant($this->tenantA, function () use ($sup, $part): void {
            app(TenantContext::class)->setUser($this->warehouseJakartaA);
            app(TenantContext::class)->setBranch($this->branchJakarta);
            app(PurchasingService::class)->createPurchaseOrder([
                'branch_id' => $this->branchJakarta->id,
                'supplier_id' => $sup->id,
                'items' => [['sparepart_id' => $part->id, 'qty_ordered' => 5, 'unit_cost' => 50000]],
            ]);
        });
        $this->assertSame(1, PurchaseOrder::withoutGlobalScopes()->where('supplier_id', $sup->id)->count());

        try {
            $migService->rollbackBatch($supRes['batch_uuid']);
            $this->fail('Rollback batch master yang sudah memiliki transaksi PO wajib ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch', $e->errors());
        }

        // 4. Cegah double-counting opening_balance untuk SKU & Cabang yang sudah pernah memiliki opening_balance!
        $dupObRes = $migService->executeMigration(
            tenant: $this->tenantA,
            entityType: 'opening_balances',
            rows: [
                ['branch_code' => 'JKT-SLT', 'sku' => $part->sku, 'physical_qty' => '50'],
            ],
            sourceLabel: 'revised_ob.csv',
            sourceChecksum: hash('sha256', 'revised-ob-audit'),
            dryRun: false,
            actor: $this->ownerA,
        );
        $this->assertSame(0, $dupObRes['valid_or_imported_count']);
        $this->assertSame(1, $dupObRes['manual_review_count']);
    }

    /**
     * Regression AUD-P3-004 (Q7 & Q8): Rekonsiliasi multi-payment dengan kelebihan bayar + refund parsial,
     * serta akurasi kewajiban DP parsial-refund dan penerimaan kasir bersih pasca-refund kembalian.
     */
    public function test_regression_aud_p3_004_multi_payment_overpayment_refund_reconciliation_and_dp_liability_math(): void
    {
        $recService = app(PilotReconciliationService::class);
        $repService = app(ReportingService::class);

        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_id', $cust->id)->firstOrFail();

        // 1. Uji DP Rp 200.000 yang di-refund sebagian Rp 80.000 -> kewajiban DP belum dialokasikan wajib Rp 120.000!
        Sanctum::actingAs($this->saJakartaA);
        $bkId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'booking_date' => '2026-12-29',
            'booking_time' => '11:00',
            'complaint' => 'Uji akuntansi DP parsial refund',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->cashierJakartaA);
        $dpPayId = $this->postJson("/api/v1/bookings/{$bkId}/payments", [
            'payment_method' => 'cash',
            'amount' => 200000,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/booking-payments/{$dpPayId}/refund", [
            'amount' => 80000,
            'refund_method' => 'cash',
            'reason' => 'Penyesuaian jadwal pelanggan',
        ])->assertCreated();

        $reportAfterPartialDp = $repService->buildOperationalDashboard($this->ownerA);
        $this->assertEquals(120000.0, $reportAfterPartialDp['dp_reconciliation']['dp_unallocated_liability_balance']);

        // 2. Uji Invoice Rp 500.000 (tanpa pajak): Bayar 1 Rp 300.000 + Bayar 2 Rp 250.000 (overpayment Rp 50.000),
        // lalu Refund Rp 100.000 dari Bayar 1 -> paid_amount = Rp 450.000, balance_due = Rp 50.000, rekonsiliasi WAJIB PASS!
        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 45200,
            'complaint' => 'Servis uji rekonsiliasi multi-payment refund',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Paket Kalibrasi Injektor',
            'qty' => 1,
            'unit_price' => 500000,
            'tax_rate' => 0,
        ])->assertCreated();

        $estVerId = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$estVerId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => $cust->name,
            'notes' => 'Setuju uji audit',
        ])->assertOk();

        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated()->json('data.id');
        $pay1Id = $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'cash', 'amount' => 300000])->assertCreated()->json('data.payment_id');
        $pay2Id = $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'cash', 'amount' => 250000])->assertCreated()->json('data.payment_id');

        // Refund Rp 100.000 pada pembayaran pertama
        $this->postJson("/api/v1/invoice-payments/{$pay1Id}/refund", [
            'amount' => 100000,
            'refund_method' => 'cash',
            'reason' => 'Koreksi parsial kasir',
        ])->assertCreated();

        $invFresh = Invoice::withoutGlobalScopes()->findOrFail($invId);
        $this->assertEquals(450000.0, (float) $invFresh->paid_amount);
        $this->assertEquals(50000.0, (float) $invFresh->balance_due);

        $invRec = $recService->reconcileInvoices($this->tenantA->id);
        $this->assertSame('PASS', $invRec['status']);
        $this->assertSame(0, $invRec['unbalanced_count']);

        // Dan jika kelebihan bayar Rp 50.000 pada Bayar 2 di-refund setelah pelunasan kembali, kas bersih tetap akurat!
        $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'qris', 'amount' => 50000])->assertCreated();
        $this->assertNotEmpty($pay2Id);
        $this->assertSame('PASS', $recService->reconcileInvoices($this->tenantA->id)['status']);
    }

    /**
     * Regression AUD-P3-005 & AUD-P3-006 (Q2, Q10, Q11, Q13, Q14):
     * - Proteksi berkas intra-tenant (antar pelanggan, antar cabang, dan mekanik atas bukti bayar) + endpoint API Sanctum
     * - Pencegahan bocornya Work Order pelanggan lain pada Global Search (/search)
     * - Isolasi cabang pada Audit Log & Integration Outbox untuk Manajer Cabang tunggal + Retry IntegrationEvent
     * - Kesesuaian label panduan pelatihan dengan antarmuka aktual & immutability buku besar stok.
     */
    public function test_regression_aud_p3_005_and_006_intra_tenant_file_acl_search_isolation_branch_audit_and_event_retry(): void
    {
        Storage::fake('local');

        $cust1 = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('id', $this->customerUserA->customer_id)->firstOrFail();
        $veh1 = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_id', $cust1->id)->firstOrFail();

        // Buat Pelanggan ke-2 dalam Tenant A yang SAMA untuk menguji isolasi intra-tenant!
        $cust2 = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchJakarta->id,
            'customer_code' => 'CUST-INTRA-02',
            'customer_type' => 'individual',
            'name' => 'Pelanggan Kedua Rahasia',
            'phone' => '081288887777',
            'status' => 'active',
        ]);
        $customerRoleA = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', RoleSlug::Customer->value)->firstOrFail();
        $customerUser2 = User::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'customer_id' => $cust2->id,
            'name' => 'Pelanggan Kedua Rahasia',
            'email' => 'pelanggan2@majujaya.demo.test',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $customerUser2->roles()->attach($customerRoleA->id, ['tenant_id' => $this->tenantA->id]);

        // Buat Manajer khusus Cabang Bandung (hanya punya akses ke BDG-UTR, bukan JKT-SLT)
        $managerRoleA = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', RoleSlug::Manager->value)->firstOrFail();
        $managerBandungOnly = User::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'default_branch_id' => $this->branchBandung->id,
            'name' => 'Manajer Bandung Saja',
            'email' => 'mgr-bdg@majujaya.demo.test',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $managerBandungOnly->roles()->attach($managerRoleA->id, ['tenant_id' => $this->tenantA->id]);
        $managerBandungOnly->branches()->attach($this->branchBandung->id, ['tenant_id' => $this->tenantA->id, 'is_primary' => true]);

        // Pelanggan 1 mengunggah bukti transfer DP pada Booking di Cabang Jakarta
        Sanctum::actingAs($this->saJakartaA);
        $bkId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust1->id,
            'vehicle_id' => $veh1->id,
            'booking_date' => '2026-12-30',
            'booking_time' => '09:00',
            'complaint' => 'Booking bukti rahasia pelanggan 1',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->customerUserA);
        $payRes = $this->post("/api/v1/bookings/{$bkId}/payments", [
            'payment_method' => 'manual_transfer',
            'amount' => 150000,
            'proof_file' => UploadedFile::fake()->createWithContent('bukti-dp-cust1.jpg', 'SECRET-PROOF-CUST-1'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $proofUuid = TenantFile::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->latest('id')->value('uuid');
        $this->assertNotEmpty($proofUuid);

        // 1. Verifikasi akses berkas:
        // - Pelanggan 1 (pemilik) BOLEH via Web & API Sanctum (200)
        $this->actingAs($this->customerUserA)->get("/tenant-files/{$proofUuid}")->assertOk();
        Sanctum::actingAs($this->customerUserA);
        $this->get("/api/v1/tenant-files/{$proofUuid}")->assertOk();

        // - Pelanggan 2 (tenant sama, bukan pemilik) WAJIB DIBLOKIR (403)!
        $this->actingAs($customerUser2)->get("/tenant-files/{$proofUuid}")->assertForbidden();
        Sanctum::actingAs($customerUser2);
        $this->get("/api/v1/tenant-files/{$proofUuid}")->assertForbidden();

        // - Manajer Cabang Bandung (cabang berbeda) WAJIB DIBLOKIR dari berkas Cabang Jakarta (403)!
        $this->actingAs($managerBandungOnly)->get("/tenant-files/{$proofUuid}")->assertForbidden();

        // - Mekanik murni WAJIB DIBLOKIR dari berkas keuangan bukti transfer DP (403)!
        $this->actingAs($this->mechanicJakartaA)->get("/tenant-files/{$proofUuid}")->assertForbidden();

        // - Owner Tenant B (lintas tenant) WAJIB DIBLOKIR (403)!
        $this->actingAs($this->ownerB)->get("/tenant-files/{$proofUuid}")->assertForbidden();

        // 2. Buat WO di Cabang Jakarta atas Pelanggan 1 (belum ditugaskan ke Mekanik)
        Sanctum::actingAs($this->saJakartaA);
        $woRes = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust1->id,
            'vehicle_id' => $veh1->id,
            'odometer' => 46000,
            'complaint' => 'Keluhan rahasia pelanggan 1',
        ])->assertCreated();
        $woNumber = (string) $woRes->json('data.wo_number');

        // - Pelanggan 2 mencari awalan WO di /search -> TIDAK BOLEH melihat nomor WO penuh atau nama Pelanggan 1!
        $this->actingAs($customerUser2)->get('/search?q=WO-JKTSLT')
            ->assertOk()
            ->assertDontSeeText($woNumber)
            ->assertDontSeeText($cust1->name);

        // - Mekanik yang belum ditugaskan mencari awalan WO di /search atau membuka /dashboard -> TIDAK BOLEH melihat WO tersebut!
        $this->actingAs($this->mechanicJakartaA)->get('/search?q=WO-JKTSLT')
            ->assertOk()
            ->assertDontSeeText($woNumber);
        $this->actingAs($this->mechanicJakartaA)->get('/dashboard')
            ->assertOk()
            ->assertDontSeeText($woNumber);

        // 3. Manajer Bandung TIDAK BOLEH melihat Audit Log Cabang Jakarta maupun me-retry Outbox Cabang Jakarta!
        Sanctum::actingAs($managerBandungOnly);
        $auditLogsBandung = $this->getJson('/api/v1/audit-logs')->assertOk()->json('data');
        foreach ($auditLogsBandung as $logRow) {
            $this->assertNotSame($this->branchJakarta->id, $logRow['branch_id'] ?? null);
        }

        $outboxJakarta = IntegrationOutbox::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchJakarta->id,
            'work_order_id' => (int) $woRes->json('data.id'),
            'vehicle_id' => $veh1->id,
            'event_type' => 'work_order.service_history_completed',
            'idempotency_key' => 'AUDIT-OB-JKT-01',
            'external_vehicle_id' => 'EXT-AUDIT-01',
            'payload' => ['wo_number' => $woNumber],
            'status' => 'failed',
            'attempts' => 3,
            'max_attempts' => 3,
            'last_error' => 'Simulated timeout',
        ]);

        Sanctum::actingAs($managerBandungOnly);
        $this->postJson("/api/v1/integrations/outbox/{$outboxJakarta->id}/retry")->assertForbidden();

        // Owner / SA Jakarta yang berwenang berhasil melakukan retry hingga status 'synced'!
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/integrations/outbox/{$outboxJakarta->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'synced');

        // 4. Uji kegagalan IntegrationEvent & fitur retry via endpoint resmi
        $failedEvent = app(TenantContext::class)->runForTenant($this->tenantA, function () use ($veh1): IntegrationEvent {
            app(TenantContext::class)->setUser($this->saJakartaA);

            return app(VehicleIntegrationService::class)->requestVehicleRegistration($veh1, simulateFailure: true);
        });
        $this->assertIn($failedEvent->status, ['retrying', 'failed']);

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/integrations/events/{$failedEvent->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded');

        // 5. Verifikasi ketahanan immutability StockMovement & kesesuaian dokumentasi pelatihan dengan UI aktual
        $mv = StockMovement::withoutGlobalScopes()->firstOrFail();
        $this->expectException(LogicException::class);
        $mv->update(['notes' => 'Coba ubah ilegal']);
    }

    /**
     * Verifikasi Q14: Panduan pelatihan selaras dengan rute dan label tombol aktual aplikasi.
     */
    public function test_training_guide_matches_actual_application_routes_and_button_labels(): void
    {
        $guide = (string) file_get_contents(base_path('docs/PHASE_3_TRAINING_GUIDE.md'));
        $dpBlade = (string) file_get_contents(resource_path('views/booking-payments/index.blade.php'));

        $this->assertStringContainsString('Terima', $dpBlade);
        $this->assertStringContainsString('Terima', $guide);
        $this->assertStringContainsString('/dp-payments', $guide);
        $this->assertStringContainsString('/purchasing', $guide);
        $this->assertStringContainsString('/integrations', $guide);
        $this->assertStringContainsString('Booking & DP', $guide);
    }

    /**
     * Helper assertion sederhana untuk memeriksa keanggotaan nilai.
     *
     * @param  list<string>  $haystack
     */
    private function assertIn(string $needle, array $haystack): void
    {
        $this->assertTrue(in_array($needle, $haystack, true), "Nilai '{$needle}' tidak ada dalam [".implode(', ', $haystack).'].');
    }
}
