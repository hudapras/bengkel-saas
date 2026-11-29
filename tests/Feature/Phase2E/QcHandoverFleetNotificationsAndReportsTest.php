<?php

namespace Tests\Feature\Phase2E;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FleetCompany;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkshopNotification;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QcHandoverFleetNotificationsAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakartaA;

    private Branch $branchBandungA;

    private User $ownerA;

    private User $saJakartaA;

    private User $cashierJakartaA;

    private User $mechanicA;

    private User $warehouseJakartaA;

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
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->mechanicA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
        $this->fleetManagerA = User::query()->where('email', 'fleet@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();

        [$this->branchJakartaA, $this->branchBandungA] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail(),
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_qc_rework_loop_handover_gate_fleet_pic_limits_whatsapp_notifications_and_p0_reports_isolation(): void
    {
        $ctx = app(TenantContext::class);
        [$customer1, $vehicle1, $vehicle2, $fleetCompany, $fleetVehicle, $partOli] = $ctx->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0001')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 4567 XYZ')->firstOrFail(),
            FleetCompany::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 9012 LOG')->firstOrFail(),
            Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail(),
        ]);

        // 1. Buat WO dengan Jasa Rp 300.000 + 1 Oli Mesin (Harga Jual Rp 420.000, HPP Rp 280.000, bebas PPN untuk uji presisi Laba Kotor)
        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer1->id,
            'vehicle_id' => $vehicle1->id,
            'odometer' => 30000,
            'complaint' => 'Ganti oli mesin & servis berkala 30.000 km',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Jasa Servis Berkala 30.000 KM',
            'qty' => 1,
            'unit_price' => 300000,
            'tax_rate' => 0,
        ])->assertCreated();

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'sparepart',
            'sparepart_id' => $partOli->id,
            'qty' => 1,
            'tax_rate' => 0,
        ])->assertCreated();

        $v1Id = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])
            ->assertCreated()
            ->json('data.versions.0.id');

        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", ['decision' => 'approved'])->assertOk();

        // Penugasan mekanik, transisi WO ke Dikerjakan, & pengeluaran stok oli ke WO
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$woId}/mechanic-assignments", [
            'mechanic_id' => $this->mechanicA->id,
            'assignment_role' => 'lead',
        ])->assertCreated();

        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/work-orders/{$woId}/mechanic-logs", [
            'log_type' => 'start',
            'notes' => 'Mulai pengerjaan servis 30k',
        ])->assertCreated();

        $resId = $ctx->withoutScope(fn () => \App\Models\StockReservation::withoutGlobalScopes()->where('work_order_id', $woId)->value('id'));
        Sanctum::actingAs($this->warehouseJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/stock-consumptions", [
            'stock_reservation_id' => $resId,
            'qty' => 1,
        ])->assertCreated();

        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/work-orders/{$woId}/mechanic-logs", [
            'log_type' => 'complete',
            'duration_minutes' => 55,
            'notes' => 'Pengerjaan selesai, siap diperiksa QC',
        ])->assertCreated();

        // 2. UJI QUALITY CONTROL GATE & REWORK LOOP
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::Qc->value,
        ])->assertOk();

        // Tolak hasil passed apabila ada item checklist berstatus fail!
        $this->postJson("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'passed',
            'items' => [
                ['item_name' => 'Kebocoran baut tap oli', 'status' => 'fail', 'notes' => 'Masih rembes halus'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['result']);

        // Catat failed_rework -> status WO otomatis kembali ke in_progress!
        $this->postJson("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'failed_rework',
            'notes' => 'Kencangkan ulang washer baut tap oli mesin',
            'items' => [
                ['item_name' => 'Kebocoran baut tap oli', 'status' => 'fail', 'notes' => 'Perlu torsi ulang'],
            ],
        ])->assertCreated();

        $this->assertSame(WorkOrderStatus::InProgress->value, $this->getJson("/api/v1/work-orders/{$woId}")->json('data.status'));

        // Masuk kembali ke QC dan nyatakan LULUS QC -> otomatis Siap Diambil + Notifikasi WhatsApp terbentuk!
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::Qc->value,
        ])->assertOk();

        $this->postJson("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'passed',
            'road_test_done' => true,
            'odometer_out' => 30005,
            'notes' => 'Kering sempurna dan lulus uji jalan 5 km',
            'items' => [
                ['item_name' => 'Kebocoran baut tap oli', 'status' => 'pass'],
                ['item_name' => 'Uji jalan & pengereman', 'status' => 'pass'],
            ],
        ])->assertCreated();

        $this->assertSame(WorkOrderStatus::ReadyForPickup->value, $this->getJson("/api/v1/work-orders/{$woId}")->json('data.status'));

        // Pastikan notifikasi ready_for_pickup beserta wa.me terbentuk untuk pelanggan
        Sanctum::actingAs($this->customerUserA);
        $notifs = $this->getJson('/api/v1/notifications')->assertOk()->json('data');
        $this->assertNotEmpty($notifs);
        $this->assertSame('ready_for_pickup', $notifs[0]['event_type']);
        $this->assertStringStartsWith('https://wa.me/62', (string) $notifs[0]['whatsapp_url']);

        // 3. UJI GATE FINANSIAL SERAH TERIMA: Serah terima SEBELUM invoice lunas WAJIB DITOLAK (422)!
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/handover", [
            'receiver_name' => 'Andi Pratama',
            'odometer_out' => 30005,
        ])->assertStatus(422)->assertJsonValidationErrors(['invoice']);

        // Terbitkan Invoice (Rp 300.000 jasa + Rp 420.000 oli = Rp 720.000) & lunasi tunai di Kasir
        Sanctum::actingAs($this->cashierJakartaA);
        $invRes = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated();
        $this->assertEquals(720000, $invRes->json('data.grand_total'));
        $invoiceId = $invRes->json('data.id');

        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'payment_method' => 'cash',
            'amount' => 720000,
        ])->assertCreated()->assertJsonPath('data.invoice.status', 'paid');

        // Sekarang Serah Terima Kendaraan BERHASIL -> WO otomatis berstatus completed & odometer kendaraan diperbarui ke 30.005 km!
        $handoverRes = $this->postJson("/api/v1/work-orders/{$woId}/handover", [
            'receiver_name' => 'Andi Pratama',
            'odometer_out' => 30005,
            'notes' => 'Kunci utama & buku servis diserahkan',
        ])->assertOk();

        $this->assertSame(WorkOrderStatus::Completed->value, $handoverRes->json('data.status'));
        $this->assertSame(30005, Vehicle::withoutGlobalScopes()->findOrFail($vehicle1->id)->current_odometer);

        // 4. UJI MANAJEMEN ARMADA & BATAS OTORISASI PERSONAL PIC (fleet_users)
        Sanctum::actingAs($this->saJakartaA);
        $this->putJson("/api/v1/fleet-companies/{$fleetCompany->id}", [
            'name' => $fleetCompany->name,
            'approval_limit_amount' => 10000000,
            'credit_limit' => 50000000,
            'payment_term_days' => 30,
        ])->assertOk();

        // Setel fleetManagerA sebagai 'viewer' terlebih dahulu -> tidak boleh menyetujui estimasi (403)!
        $this->postJson("/api/v1/fleet-companies/{$fleetCompany->id}/pics", [
            'user_id' => $this->fleetManagerA->id,
            'fleet_role' => 'viewer',
        ])->assertOk();

        $fleetCustomer = $ctx->withoutScope(fn () => Customer::withoutTenantScope()->where('fleet_company_id', $fleetCompany->id)->firstOrFail());
        $fleetWoId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $fleetCustomer->id,
            'vehicle_id' => $fleetVehicle->id,
            'odometer' => 88000,
            'complaint' => 'Overhaul kopling unit operasional',
        ])->assertCreated()->json('data.id');

        $fleetEstVer1 = $this->postJson("/api/v1/work-orders/{$fleetWoId}/estimates", [
            'items' => [
                ['item_type' => 'service', 'item_name' => 'Jasa Overhaul Kopling', 'qty' => 1, 'unit_price' => 1500000, 'tax_rate' => 0],
            ],
        ])->assertCreated()->json('data.versions.0.id');

        Sanctum::actingAs($this->fleetManagerA);
        $this->postJson("/api/v1/estimate-versions/{$fleetEstVer1}/decide", ['decision' => 'approved'])->assertForbidden();

        // Ubah ke pic_approver dengan limit personal Rp 1.000.000 -> estimasi Rp 1.500.000 tetap ditolak 422!
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/fleet-companies/{$fleetCompany->id}/pics", [
            'user_id' => $this->fleetManagerA->id,
            'fleet_role' => 'pic_approver',
            'approval_limit' => 1000000,
        ])->assertOk();

        Sanctum::actingAs($this->fleetManagerA);
        $this->postJson("/api/v1/estimate-versions/{$fleetEstVer1}/decide", ['decision' => 'approved'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['grand_total']);

        // Naikkan limit personal PIC ke Rp 2.000.000 -> kini persetujuan BERHASIL & terbitkan Invoice Tempo Armada!
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/fleet-companies/{$fleetCompany->id}/pics", [
            'user_id' => $this->fleetManagerA->id,
            'fleet_role' => 'pic_approver',
            'approval_limit' => 2000000,
        ])->assertOk();

        Sanctum::actingAs($this->fleetManagerA);
        $this->postJson("/api/v1/estimate-versions/{$fleetEstVer1}/decide", ['decision' => 'approved'])->assertOk();

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/work-orders/{$fleetWoId}/invoices")->assertCreated();

        $fleetSummary = $this->getJson("/api/v1/fleet-companies/{$fleetCompany->id}")->assertOk()->json('data.consolidated_summary');
        $this->assertEquals(1500000, $fleetSummary['total_invoiced']);
        $this->assertEquals(1500000, $fleetSummary['outstanding_receivables']);
        $this->assertEquals(48500000, $fleetSummary['remaining_credit_limit']);

        // 5. UJI AKURASI AKUNTANSI 7 LAPORAN P0: DP Tanpa Invoice TIDAK BOLEH Dihitung Penjualan!
        Sanctum::actingAs($this->saJakartaA);
        $unallocatedBookingId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer1->id,
            'vehicle_id' => $vehicle2->id,
            'booking_date' => now()->toDateString(),
            'booking_time' => '13:00',
            'complaint' => 'Booking dengan DP titipan belum check-in',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/bookings/{$unallocatedBookingId}/payments", [
            'payment_method' => 'cash',
            'amount' => 250000,
        ])->assertCreated();

        // Kasir Jakarta TIDAK BOLEH mengintip laporan Cabang Bandung (403)!
        $this->getJson('/api/v1/reports/summary?branch_id='.$this->branchBandungA->id)->assertForbidden();

        // Laporan Cabang Jakarta:
        // - Penjualan Invoice Sah = Rp 720.000 (WO 1) + Rp 1.500.000 (WO Armada) = Rp 2.220.000 (DP Rp 250.000 TIDAK masuk penjualan!)
        // - Laba Kotor Suku Cadang = Rp 420.000 - Rp 310.000 (HPP OLI-5W30-4L) = Rp 110.000
        // - Kewajiban DP Belum Dialokasikan = Rp 250.000
        // - Piutang Berjalan = Rp 1.500.000
        $reportData = $this->getJson('/api/v1/reports/summary?branch_id='.$this->branchJakartaA->id)
            ->assertOk()
            ->json('data');

        $this->assertEquals(2220000, $reportData['revenue_summary']['total_invoiced_sales']);
        $this->assertEquals(1800000, $reportData['revenue_summary']['service_revenue']);
        $this->assertEquals(420000, $reportData['revenue_summary']['sparepart_revenue']);
        $this->assertEquals(310000, $reportData['revenue_summary']['sparepart_cogs_snapshot']);
        $this->assertEquals(110000, $reportData['revenue_summary']['sparepart_gross_profit']);
        $this->assertEquals(250000, $reportData['dp_reconciliation']['dp_unallocated_liability_balance']);
        $this->assertEquals(1500000, $reportData['payment_and_receivables']['active_receivables_total']);
        $this->assertEquals(720000, $reportData['payment_and_receivables']['net_collected_by_method']['cash']);

        // Ekspor CSV berhasil diunduh
        $csvRes = $this->get('/api/v1/reports/export?branch_id='.$this->branchJakartaA->id);
        $csvRes->assertOk();

        // Isolasi Lintas Tenant: Tenant B memiliki Rp 0 penjualan dari transaksi Tenant A & 0 notifikasi Tenant A!
        Sanctum::actingAs($this->ownerB);
        $reportTenantB = $this->getJson('/api/v1/reports/summary')->assertOk()->json('data');
        $this->assertEquals(0, $reportTenantB['revenue_summary']['total_invoiced_sales']);
        $this->assertSame(0, WorkshopNotification::query()->count());

        // Verifikasi halaman Web iOS Liquid Glass Phase 2E (Laporan, Armada, Notifikasi & Tab QC WO)
        $this->actingAs($this->ownerA)->get('/reports')->assertOk()->assertSeeText('Laba Kotor Suku Cadang');
        $this->actingAs($this->ownerA)->get('/fleet-companies')->assertOk();
        $this->actingAs($this->ownerA)->get("/fleet-companies/{$fleetCompany->id}")->assertOk()->assertSeeText('Total Tagihan Armada');
        $this->actingAs($this->ownerA)->get('/notifications')->assertOk();
        $this->actingAs($this->ownerA)->get("/work-orders/{$woId}?tab=qc")->assertOk()->assertSeeText('Riwayat Pemeriksaan Quality Control');
    }
}
