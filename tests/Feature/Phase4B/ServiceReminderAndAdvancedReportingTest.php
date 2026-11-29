<?php

namespace Tests\Feature\Phase4B;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ServiceReminder;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkshopNotification;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceReminderAndAdvancedReportingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakarta;

    private Branch $branchBandung;

    private User $ownerA;

    private User $saJakartaA;

    private User $warehouseJakartaA;

    private User $cashierJakartaA;

    private User $mechanicJakartaA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->mechanicJakartaA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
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

    public function test_phase4b_service_reminder_auto_schedule_zero_fake_odometer_no_duplicate_send_and_consent_opt_out(): void
    {
        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $vehType = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->value('vehicle_type_id');

        // 1. Buat kendaraan baru dengan odometer = 0 -> pastikan target_odometer TIDAK DIKARANG (null)!
        $vehZeroOdo = Vehicle::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'customer_id' => $cust->id,
            'vehicle_type_id' => $vehType,
            'plate_number' => 'B 4001 ZRO',
            'brand' => 'Suzuki',
            'model' => 'Ertiga',
            'current_odometer' => 0,
            'status' => 'active',
        ]);

        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $vehZeroOdo->id,
            'odometer' => 0,
            'complaint' => 'Pengecekan unit tanpa odometer tercatat',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Inspeksi Umum',
            'qty' => 1,
            'unit_price' => 100000,
            'tax_rate' => 0,
        ])->assertCreated();

        $estVerId = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$estVerId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => $cust->name,
            'notes' => 'OK',
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'passed',
            'items' => [['item_name' => 'Pemeriksaan akhir', 'status' => 'pass']],
        ])->assertCreated();

        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'cash', 'amount' => 100000])->assertCreated();
        $this->postJson("/api/v1/work-orders/{$woId}/handover", ['receiver_name' => $cust->name, 'odometer_out' => 0])->assertOk();

        // Pastikan pengingat otomatis terbentuk dengan target_odometer === null (tidak mengarang angka!)
        $autoRem = ServiceReminder::withoutGlobalScopes()->where('source_work_order_id', $woId)->firstOrFail();
        $this->assertSame('scheduled', $autoRem->status);
        $this->assertNull($autoRem->base_odometer);
        $this->assertNull($autoRem->target_odometer);

        // 2. Ubah scheduled_date menjadi hari ini & jalankan scheduler DUA KALI -> hanya terkirim 1x (tidak berulang)!
        $autoRem->update(['scheduled_date' => now()->toDateString()]);
        $this->assertSame(0, Artisan::call('reminders:process-due', ['--tenant' => $this->tenantA->slug]));
        $this->assertSame('sent', $autoRem->fresh()->status);
        $notifCountAfterFirstRun = WorkshopNotification::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->where('event_type', 'service_reminder_due')
            ->count();
        $this->assertSame(1, $notifCountAfterFirstRun);

        // Eksekusi kedua scheduler -> tidak boleh mengirim ulang!
        $this->assertSame(0, Artisan::call('reminders:process-due', ['--tenant' => $this->tenantA->slug]));
        $this->assertSame(
            1,
            WorkshopNotification::withoutGlobalScopes()
                ->where('tenant_id', $this->tenantA->id)
                ->where('event_type', 'service_reminder_due')
                ->count()
        );

        // 3. Uji opt-out persetujuan pelanggan: pengingat baru jatuh tempo TIDAK dikirim jika pelanggan opt-out!
        Sanctum::actingAs($this->saJakartaA);
        $this->putJson("/api/v1/customers/{$cust->id}/communication-consent", [
            'communication_opt_in' => false,
        ])->assertOk();

        $manualRemId = $this->postJson("/api/v1/vehicles/{$vehZeroOdo->id}/service-reminders", [
            'scheduled_date' => now()->subDay()->toDateString(),
            'notes' => 'Pengingat saat pelanggan sudah opt-out',
        ])->assertCreated()->json('data.id');

        $this->assertSame(0, Artisan::call('reminders:process-due', ['--tenant' => $this->tenantA->slug]));
        $this->assertSame('cancelled', ServiceReminder::withoutGlobalScopes()->findOrFail($manualRemId)->status);
        $this->assertSame(1, WorkshopNotification::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('event_type', 'service_reminder_due')->count());
    }

    public function test_phase4b_advanced_reports_historical_cogs_returns_zero_balance_stock_and_isolated_xlsx_pdf_exports(): void
    {
        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('customer_id', $cust->id)->firstOrFail();
        $partOli = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail();

        // Buat SKU baru TANPA saldo stok (qty = 0) untuk memverifikasi laporan nilai stok menampilkan item tanpa saldo!
        Sanctum::actingAs($this->warehouseJakartaA);
        $this->postJson('/api/v1/spareparts', [
            'sku' => 'PART-ZERO-BAL',
            'name' => 'Filter Kabin Tanpa Saldo',
            'unit' => 'pcs',
            'cost_price' => 95000,
            'selling_price' => 150000,
            'default_min_stock' => 2,
        ])->assertCreated();

        // Jual 2 galon Oli @ Rp 420.000 (HPP awal Rp 310.000), pakai 2, lalu retur 1 galon sebelum/saat koreksi!
        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 50000,
            'complaint' => 'Ganti oli mesin uji HPP historis',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'sparepart',
            'sparepart_id' => $partOli->id,
            'qty' => 2,
            'tax_rate' => 0,
        ])->assertCreated();

        $estVerId = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$estVerId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => $cust->name,
            'notes' => 'Setuju',
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();

        $resId = $this->getJson("/api/v1/work-orders/{$woId}/stock-reservations")->json('data.0.id');
        Sanctum::actingAs($this->warehouseJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/stock-consumptions", [
            'stock_reservation_id' => $resId,
            'qty' => 2,
        ])->assertCreated();
        // Retur 1 galon oli kembali ke gudang -> terjual bersih = 1 galon!
        $this->postJson("/api/v1/stock-reservations/{$resId}/return", [
            'qty' => 1,
            'notes' => '1 galon batal dipakai',
        ])->assertCreated();

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated();

        // Ubah harga beli terbaru oli menjadi Rp 390.000 SETELAH invoice terbit -> BUKTIKAN HPP historis (Rp 310.000) TIDAK TERGANTI!
        Sanctum::actingAs($this->warehouseJakartaA);
        $this->postJson('/api/v1/inventory/stock-in', [
            'branch_id' => $this->branchJakarta->id,
            'sparepart_id' => $partOli->id,
            'qty' => 5,
            'unit_cost' => 390000,
        ])->assertCreated();

        // 1. Verifikasi Laporan Laba Kotor Suku Cadang (1 galon bersih: 420.000 - 310.000 = Rp 110.000!)
        Sanctum::actingAs($this->ownerA);
        $gp = $this->getJson('/api/v1/reports/sparepart-gross-profit?sparepart_id='.$partOli->id)
            ->assertOk()
            ->json('data');

        $this->assertStringContainsString('BUKAN Laba Bersih', $gp['disclaimer']);
        $this->assertEquals(420000.0, $gp['summary']['net_sparepart_sales']);
        $this->assertEquals(310000.0, $gp['summary']['historical_cogs']);
        $this->assertEquals(110000.0, $gp['summary']['sparepart_gross_profit']);

        // 2. Verifikasi Laporan Nilai Stok menampilkan item bersaldo 0 (PART-ZERO-BAL)
        $sv = $this->getJson('/api/v1/reports/stock-valuation?branch_id='.$this->branchJakarta->id)
            ->assertOk()
            ->json('data');
        $this->assertGreaterThanOrEqual(1, $sv['summary']['zero_balance_count']);

        // 3. Verifikasi Ekspor Excel (.xlsx) & PDF (.pdf) valid serta terisolasi dari Tenant B!
        $xlsxResp = $this->get('/api/v1/reports/export?report_type=sparepart_gross_profit&format=xlsx');
        $xlsxResp->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxResp->headers->get('Content-Type'));
        $xlsxBinary = $xlsxResp->streamedContent();
        $this->assertSame('PK', substr($xlsxBinary, 0, 2)); // Header ZIP OpenXML .xlsx asli!

        $pdfResp = $this->get('/api/v1/reports/export?report_type=stock_valuation&format=pdf');
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));
        $pdfBinary = $pdfResp->streamedContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdfBinary);
        $this->assertStringContainsString('Maju Jaya Otomotif', $pdfBinary);
        $this->assertStringNotContainsString('Sentosa Motor', $pdfBinary);

        // Tenant B mengekspor PDF -> tidak boleh memuat SKU khusus Tenant A ('PART-ZERO-BAL')!
        Sanctum::actingAs($this->ownerB);
        $pdfTenantB = $this->get('/api/v1/reports/export?report_type=stock_valuation&format=pdf')->streamedContent();
        $this->assertStringNotContainsString('PART-ZERO-BAL', $pdfTenantB);
    }
}
