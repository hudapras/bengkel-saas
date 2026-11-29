<?php

namespace Tests\Feature\Audit;

use App\Enums\BookingPaymentStatus;
use App\Enums\BookingStatus;
use App\Enums\WorkOrderStatus;
use App\Integrations\Payment\SandboxPaymentGatewayProvider;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingSlot;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\IntegrationEvent;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleService;
use App\Models\WorkOrder;
use App\Services\Booking\BookingService;
use App\Services\Integration\VehicleIntegrationService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase2EndToEndAuditTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchA1Jakarta;

    private Branch $branchA2Bandung;

    private Branch $branchB1Surabaya;

    private User $ownerA;

    private User $saJakartaA;

    private User $cashierJakartaA;

    private User $mechanicA;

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
        $this->mechanicA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();

        [$this->branchA1Jakarta, $this->branchA2Bandung, $this->branchB1Surabaya] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->where('branch_code', 'SBY-PST')->firstOrFail(),
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_full_simulated_e2e_journey_across_two_tenants_and_multiple_branches_with_balance_and_history_consistency(): void
    {
        Storage::fake('local');

        $ctx = app(TenantContext::class);
        [$vehicleCustomerA, $fleetCustomerA, $fleetVehicleA, $serviceA, $customerB, $vehicleB] = $ctx->withoutScope(fn () => [
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0002')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 9012 LOG')->firstOrFail(),
            VehicleService::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('code', 'SRV-MBL-01')->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
        ]);

        // Konfigurasi DP Wajib di Tenant A (Rp 100.000) & Tanpa DP di Tenant B
        Sanctum::actingAs($this->ownerA);
        $this->putJson('/api/v1/dp-settings', [
            'dp_mode' => 'mandatory',
            'calculation_type' => 'fixed',
            'fixed_amount' => 100000,
            'percentage_value' => 20,
            'payment_deadline_minutes' => 60,
            'refundable_before_hours' => 24,
        ])->assertOk();

        // =========================================================================
        // LANGKAH 1: Pelanggan melakukan booking di Cabang A1 & Cabang A2 + Tenant B di Cabang B1
        // =========================================================================
        Sanctum::actingAs($this->customerUserA);
        $bookingA1Res = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1Jakarta->id,
            'vehicle_id' => $vehicleCustomerA->id,
            'booking_date' => '2026-12-22',
            'booking_time' => '09:00',
            'service_ids' => [$serviceA->id],
            'complaint' => 'Servis berkala & rem bunyi',
        ])->assertCreated();
        $bookingA1Id = $bookingA1Res->json('data.id');
        $this->assertSame(BookingStatus::WaitingDp->value, $bookingA1Res->json('data.status'));

        // Pelanggan yang sama melakukan booking kedua di Cabang A2 (Bandung) pada tanggal berbeda
        $bookingA2Res = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA2Bandung->id,
            'vehicle_id' => $vehicleCustomerA->id,
            'booking_date' => '2026-12-28',
            'booking_time' => '10:00',
            'complaint' => 'Pengecekan AC di Bandung',
        ])->assertCreated();
        $bookingA2Id = $bookingA2Res->json('data.id');

        // Tenant B membuat booking paralel di jam yang sama tanpa benturan nomor atau kuota slot Tenant A
        Sanctum::actingAs($this->ownerB);
        $bookingB1Res = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchB1Surabaya->id,
            'customer_id' => $customerB->id,
            'vehicle_id' => $vehicleB->id,
            'booking_date' => '2026-12-22',
            'booking_time' => '09:00',
            'complaint' => 'Ganti oli HR-V Surabaya',
        ])->assertCreated();
        $bookingB1Id = $bookingB1Res->json('data.id');
        $this->assertSame(BookingStatus::Confirmed->value, $bookingB1Res->json('data.status'));

        // =========================================================================
        // SKENARIO NEGATIF: DP Gagal (Ditolak Kasir) -> Booking tetap belum dikonfirmasi
        // =========================================================================
        Sanctum::actingAs($this->customerUserA);
        $badPaymentId = $this->post("/api/v1/bookings/{$bookingA1Id}/payments", [
            'payment_method' => 'manual_transfer',
            'amount' => 100000,
            'proof_file' => UploadedFile::fake()->create('blur.jpg', 50, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/booking-payments/{$badPaymentId}/verify", [
            'decision' => 'reject',
            'notes' => 'Foto buram & dana belum masuk',
        ])->assertOk()->assertJsonPath('data.status', BookingPaymentStatus::Failed->value);

        $this->assertSame(BookingStatus::WaitingDp->value, Booking::withoutGlobalScopes()->find($bookingA1Id)->status);
        $this->assertEquals(0, (float) Booking::withoutGlobalScopes()->find($bookingA1Id)->dp_paid_amount);

        // =========================================================================
        // LANGKAH 2: Pelanggan membayar DP sah -> Kasir verifikasi -> Booking Terkonfirmasi
        // =========================================================================
        Sanctum::actingAs($this->customerUserA);
        $validPaymentId = $this->withHeader('Idempotency-Key', 'AUDIT-DP-VALID-01')
            ->post("/api/v1/bookings/{$bookingA1Id}/payments", [
                'payment_method' => 'manual_transfer',
                'amount' => 100000,
                'proof_file' => UploadedFile::fake()->create('valid-slip.jpg', 80, 'image/jpeg'),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        // Pengiriman ganda dengan Idempotency-Key yang sama pada booking yang sama mengembalikan transaksi yang sama
        $duplicatePaymentId = $this->withHeader('Idempotency-Key', 'AUDIT-DP-VALID-01')
            ->post("/api/v1/bookings/{$bookingA1Id}/payments", [
                'payment_method' => 'manual_transfer',
                'amount' => 100000,
                'proof_file' => UploadedFile::fake()->create('valid-slip-dup.jpg', 80, 'image/jpeg'),
            ], ['Accept' => 'application/json'])->json('data.id');
        $this->assertSame($validPaymentId, $duplicatePaymentId);

        // UJI REGRESI FAIL-06: Penggunaan ulang Idempotency-Key milik Booking A1 pada Booking A2 WAJIB ditolak (422)
        $this->withHeader('Idempotency-Key', 'AUDIT-DP-VALID-01')
            ->post("/api/v1/bookings/{$bookingA2Id}/payments", [
                'payment_method' => 'manual_transfer',
                'amount' => 100000,
                'proof_file' => UploadedFile::fake()->create('cross-booking.jpg', 80, 'image/jpeg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->flushHeaders();

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/booking-payments/{$validPaymentId}/verify", [
            'decision' => 'approve',
            'notes' => 'Mutasi sah Rp 100.000',
        ])->assertOk()->assertJsonPath('data.status', BookingPaymentStatus::Success->value);

        $this->assertSame(BookingStatus::Confirmed->value, Booking::withoutGlobalScopes()->find($bookingA1Id)->status);

        // =========================================================================
        // UJI REGRESI FAIL-01: Refund DP pada booking DP wajib SEBELUM check-in mengembalikan status ke waiting_dp!
        // =========================================================================
        Sanctum::actingAs($this->ownerA);
        $payA2Id = $this->postJson("/api/v1/bookings/{$bookingA2Id}/payments", [
            'payment_method' => 'cash',
            'amount' => 100000,
        ])->assertCreated()->json('data.id');
        $this->assertSame(BookingStatus::Confirmed->value, Booking::withoutGlobalScopes()->find($bookingA2Id)->status);

        $this->postJson("/api/v1/booking-payments/{$payA2Id}/refund", [
            'amount' => 100000,
            'refund_method' => 'cash',
            'reason' => 'Uji konsistensi refund penuh sebelum check-in',
        ])->assertCreated();

        // Status booking A2 WAJIB kembali ke waiting_dp karena saldo DP bersih kini Rp 0 (< Rp 100.000)!
        $revertedA2 = Booking::withoutGlobalScopes()->findOrFail($bookingA2Id);
        $this->assertSame(BookingStatus::WaitingDp->value, $revertedA2->status);
        $this->assertEquals(0, (float) $revertedA2->dp_paid_amount);

        // =========================================================================
        // UJI REGRESI FAIL-02: Pembayaran terlambat / diverifikasi setelah slot dilepas (dibatalkan)
        // =========================================================================
        Sanctum::actingAs($this->customerUserA);
        $latePaymentId = $this->post("/api/v1/bookings/{$bookingA2Id}/payments", [
            'payment_method' => 'manual_transfer',
            'amount' => 100000,
            'proof_file' => UploadedFile::fake()->create('late-slip.jpg', 64, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        // Batalkan booking A2 (melepas slot!) sebelum kasir memverifikasi bukti transfer
        $this->postJson("/api/v1/bookings/{$bookingA2Id}/cancel", [
            'reason' => 'Pelanggan membatalkan rencana ke Bandung',
        ])->assertOk();

        // Saat Owner/Kasir tetap mengesahkan dana karena uang terlanjur masuk rekening,
        // booking TIDAK BOLEH aktif kembali (slot sudah lepas) dan dana ditandai overpayment_amount untuk direfund!
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/booking-payments/{$latePaymentId}/verify", [
            'decision' => 'approve',
        ])->assertOk();

        $latePaymentModel = BookingPayment::withoutGlobalScopes()->findOrFail($latePaymentId);
        $this->assertEquals(100000, (float) $latePaymentModel->overpayment_amount);
        $this->assertSame(BookingStatus::Cancelled->value, Booking::withoutGlobalScopes()->find($bookingA2Id)->status);

        // =========================================================================
        // UJI REGRESI FAIL-03: Penolakan ketidakcocokan pemilik customer_id vs vehicle_id
        // =========================================================================
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1Jakarta->id,
            'customer_id' => $this->customerUserA->customer_id, // Andi Pratama
            'vehicle_id' => $fleetVehicleA->id,                 // Milik PT Nusantara Logistik!
            'booking_date' => '2026-12-23',
            'booking_time' => '14:00',
            'complaint' => 'Coba silang pemilik',
        ])->assertStatus(422)->assertJsonValidationErrors(['vehicle_id']);

        // =========================================================================
        // LANGKAH 3 & 4: Kendaraan Check-in & Service Advisor menerbitkan Work Order
        // =========================================================================
        $checkinRes = $this->post('/api/v1/checkins', [
            'booking_id' => $bookingA1Id,
            'odometer_value' => 25200,
            'fuel_level' => 'three_quarter',
            'customer_complaint' => 'Servis berkala 25.000 km & cek rem depan',
            'photos' => [
                'front' => UploadedFile::fake()->create('front.jpg', 90, 'image/jpeg'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $woA1Id = $checkinRes->json('data.work_order.id');
        $this->assertSame('synced', $checkinRes->json('data.odometer_reading.sync_status'));

        // UJI REGRESI FAIL-04: Diskon melebihi harga item harus ditolak demi konsistensi persamaan akuntansi!
        $this->postJson("/api/v1/work-orders/{$woA1Id}/items", [
            'item_type' => 'service',
            'item_name' => 'Spooring & Balancing',
            'qty' => 1,
            'unit_price' => 200000,
            'discount_amount' => 250000, // Lebih besar dari harga!
        ])->assertStatus(422)->assertJsonValidationErrors(['discount_amount']);

        // Penambahan item valid menjaga persamaan (qty * price - discount + tax == subtotal)
        $validItemRes = $this->postJson("/api/v1/work-orders/{$woA1Id}/items", [
            'item_type' => 'service',
            'item_name' => 'Spooring & Balancing',
            'qty' => 1,
            'unit_price' => 200000,
            'discount_amount' => 20000,
            'tax_rate' => 11,
        ])->assertCreated();
        // (200.000 - 20.000) + 11% (19.800) = 199.800
        $this->assertEquals(199800, $validItemRes->json('data.subtotal'));

        // Tambahkan 1 galon oli katalog gudang (OLI-5W30-4L, stok awal JKT: 20) pada WO
        $partOli = $ctx->withoutScope(
            fn () => Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail()
        );
        $this->postJson("/api/v1/work-orders/{$woA1Id}/items", [
            'item_type' => 'sparepart',
            'sparepart_id' => $partOli->id,
            'qty' => 1,
            'tax_rate' => 11,
        ])->assertCreated();

        // =========================================================================
        // LANGKAH 5, 6 & 7 (PHASE 2B & 2C): Estimasi V1 Dibuat, Disetujui & Stok Sparepart Otomatis Direservasi
        // =========================================================================
        $estV1Res = $this->postJson("/api/v1/work-orders/{$woA1Id}/estimates", [
            'customer_notes' => 'Estimasi awal servis berkala, oli & spooring',
        ])->assertCreated();
        $v1Id = $estV1Res->json('data.versions.0.id');
        $this->assertSame(WorkOrderStatus::WaitingApproval->value, WorkOrder::withoutGlobalScopes()->find($woA1Id)->status);

        // Pembuktian Mekanik TIDAK BERWENANG menyetujui/mengubah status WO (Approval/Transisi tidak sah -> 403)
        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/work-orders/{$woA1Id}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertForbidden();

        // Pelanggan menyetujui Estimasi V1 -> memicu reservasi otomatis 1 galon OLI-5W30-4L!
        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", [
            'decision' => 'approved',
            'notes' => 'Setuju dikerjakan sesuai V1',
        ])->assertOk();

        $invOliJkt = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchA1Jakarta->id)
            ->where('sparepart_id', $partOli->id)
            ->firstOrFail();
        $this->assertEquals(20, (float) $invOliJkt->qty_on_hand);
        $this->assertEquals(1, (float) $invOliJkt->qty_reserved);

        // =========================================================================
        // LANGKAH 8, 9, 10, 11 & 12 (PHASE 2B & 2C): Penugasan Mekanik, Pemakaian Sparepart, Temuan Tambahan & Revisi V2
        // =========================================================================
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woA1Id}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
            'notes' => 'Estimasi V1 disetujui, mulai pengerjaan',
        ])->assertOk();

        // Langkah 10: Suku cadang yang direservasi dikeluarkan/digunakan ke WO -> stok fisik turun dari 20 menjadi 19!
        $resId = $this->getJson("/api/v1/work-orders/{$woA1Id}/stock-reservations")->assertOk()->json('data.0.id');
        $this->postJson("/api/v1/work-orders/{$woA1Id}/stock-consumptions", [
            'stock_reservation_id' => $resId,
            'qty' => 1,
        ])->assertCreated();
        $this->assertEquals(19, (float) $invOliJkt->fresh()->qty_on_hand);
        $this->assertEquals(0, (float) $invOliJkt->fresh()->qty_reserved);

        $asgId = $this->postJson("/api/v1/work-orders/{$woA1Id}/mechanic-assignments", [
            'mechanic_id' => $this->mechanicA->id,
            'assignment_role' => 'lead',
            'estimated_minutes' => 60,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/work-orders/{$woA1Id}/mechanic-logs", [
            'mechanic_assignment_id' => $asgId,
            'log_type' => 'start',
        ])->assertCreated();

        $findingId = $this->postJson("/api/v1/work-orders/{$woA1Id}/mechanic-logs", [
            'mechanic_assignment_id' => $asgId,
            'log_type' => 'additional_finding',
            'notes' => 'Filter udara mesin sangat kotor perlu diganti',
            'requested_items_payload' => [
                ['item_type' => 'sparepart', 'item_name' => 'Filter Udara Mesin Original', 'qty' => 1, 'unit_price' => 180000],
            ],
        ])->assertCreated()->json('data.id');

        // SA mengonversi temuan mekanik menjadi Estimasi Revisi V2 -> WO kembali ke Menunggu Persetujuan
        Sanctum::actingAs($this->saJakartaA);
        $estV2Res = $this->postJson("/api/v1/mechanic-logs/{$findingId}/convert-to-estimate")->assertCreated();
        $v2Data = collect($estV2Res->json('data.versions'))->firstWhere('version_code', 'V2');
        $this->assertSame(WorkOrderStatus::WaitingApproval->value, WorkOrder::withoutGlobalScopes()->find($woA1Id)->status);

        // Pelanggan menyetujui Estimasi Revisi V2
        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v2Data['id']}/decide", [
            'decision' => 'approved',
            'notes' => 'Setuju ganti filter udara',
        ])->assertOk();

        // SA mengembalikan WO ke Dikerjakan -> Mekanik menyelesaikan pekerjaan & sinkronisasi offline draft -> Masuk QC
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woA1Id}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertOk();

        Sanctum::actingAs($this->mechanicA);
        $this->postJson('/api/v1/mechanic-tasks/sync-batch', [
            'drafts' => [[
                'work_order_id' => $woA1Id,
                'mechanic_assignment_id' => $asgId,
                'client_draft_uuid' => 'E2E-OFFLINE-DRAFT-01',
                'log_type' => 'complete',
                'duration_minutes' => 55,
                'notes' => 'Seluruh pekerjaan V1 & V2 tuntas',
            ]],
        ])->assertOk();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woA1Id}/transition", [
            'status' => WorkOrderStatus::Qc->value,
            'notes' => 'Pekerjaan mekanik selesai, lanjut pemeriksaan QC',
        ])->assertOk();

        // =========================================================================
        // LANGKAH 13, 14, 15, 16, 17 & 18 (PHASE 2D & 2E): QC, Invoice, Alokasi DP, Void/Reissue, Pelunasan, Serah Terima & WO Selesai
        // =========================================================================
        $this->postJson("/api/v1/work-orders/{$woA1Id}/qc", [
            'result' => 'passed',
            'road_test_done' => true,
            'odometer_out' => 25208,
            'notes' => 'Lulus uji jalan & pengereman prima',
            'items' => [
                ['item_name' => 'Kesesuaian item WO V1 & V2', 'status' => 'pass'],
                ['item_name' => 'Kebocoran & baut pengikat', 'status' => 'pass'],
            ],
        ])->assertCreated();
        $this->assertSame(WorkOrderStatus::ReadyForPickup->value, WorkOrder::withoutGlobalScopes()->find($woA1Id)->status);

        // Langkah 14 & 15: Kasir menerbitkan Invoice -> DP Rp 100.000 dari Booking A1 otomatis dialokasikan!
        Sanctum::actingAs($this->cashierJakartaA);
        $firstInvoiceRes = $this->postJson("/api/v1/work-orders/{$woA1Id}/invoices")->assertCreated();
        $firstInvoiceId = $firstInvoiceRes->json('data.id');
        $this->assertEquals(100000, (float) $firstInvoiceRes->json('data.dp_allocated_amount'));

        // Uji Pembatalan Invoice (Void & Reissue): DP Rp 100.000 otomatis dilepas dari invoice lama & dialokasikan ke invoice pengganti!
        $voidRes = $this->postJson("/api/v1/invoices/{$firstInvoiceId}/void", [
            'reason' => 'Penyesuaian keterangan cetakan pelanggan',
            'reissue' => true,
        ])->assertOk();
        $this->assertSame('voided', $voidRes->json('data.voided_invoice.status'));
        $activeInvoiceId = $voidRes->json('data.reissued_invoice.id');
        $remainingBalance = (float) $voidRes->json('data.reissued_invoice.balance_due');
        $this->assertEquals(100000, (float) $voidRes->json('data.reissued_invoice.dp_allocated_amount'));
        $this->assertGreaterThan(0, $remainingBalance);

        // Langkah 16: Pelanggan melunasi sisa tagihan di kasir
        $this->postJson("/api/v1/invoices/{$activeInvoiceId}/payments", [
            'payment_method' => 'qris',
            'amount' => $remainingBalance,
            'payment_reference' => 'QRIS-E2E-SETTLE-01',
        ])->assertCreated()->assertJsonPath('data.invoice.status', 'paid');

        // Langkah 17, 18 & 19: Kendaraan diserahkan (Handover) -> Work Order otomatis SELESAI (completed) & Riwayat Servis otomatis terkirim ke Aplikasi Kendaraan!
        $handoverRes = $this->postJson("/api/v1/work-orders/{$woA1Id}/handover", [
            'receiver_name' => 'Andi Pratama',
            'odometer_out' => 25208,
            'notes' => 'Kendaraan diserahkan dalam kondisi bersih & lunas',
        ])->assertOk();
        $this->assertSame(WorkOrderStatus::Completed->value, $handoverRes->json('data.status'));

        $outboxA1 = \App\Models\IntegrationOutbox::withoutGlobalScopes()->where('work_order_id', $woA1Id)->firstOrFail();
        $this->assertSame('synced', $outboxA1->status);
        $this->assertSame(25208, $outboxA1->payload['odometer_out']);

        // =========================================================================
        // UJI REGRESI FAIL-05: Integration Retry menaikkan attempts hingga batas max_attempts -> failed
        // =========================================================================
        $ctx->setUser($this->ownerA);
        $ctx->setTenant($this->tenantA);
        $intService = app(VehicleIntegrationService::class);

        $failingEvent = IntegrationEvent::query()->create([
            'event_uuid' => 'EVT-RETRY-MAX-TEST-001',
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->ownerA->id,
            'provider' => 'mock_vehicle_provider',
            'direction' => 'outbound',
            'event_type' => 'vehicle.odometer_update_request',
            'entity_type' => Vehicle::class,
            'entity_id' => $vehicleCustomerA->id,
            'external_id' => 'EXT-FAIL-RETRY',
            'request_payload' => ['external_vehicle_id' => 'EXT-FAIL-RETRY', 'odometer' => 26000],
            'status' => 'retrying',
            'attempts' => 1,
            'max_attempts' => 3,
        ]);

        // Retry ke-2 masih gagal -> attempts = 2, status = retrying
        $intService->retryEvent($failingEvent);
        $this->assertSame(2, $failingEvent->fresh()->attempts);
        $this->assertSame('retrying', $failingEvent->fresh()->status);

        // Retry ke-3 gagal mencapai max_attempts (3) -> status WAJIB menjadi 'failed'!
        $intService->retryEvent($failingEvent->fresh());
        $this->assertSame(3, $failingEvent->fresh()->attempts);
        $this->assertSame('failed', $failingEvent->fresh()->status);

        // Verifikasi SandboxPaymentGatewayProvider HMAC Signature Verification menolak signature palsu
        $gateway = app(SandboxPaymentGatewayProvider::class);
        $rawBody = json_encode(['tx' => 'SBX-01', 'status' => 'success']);
        $this->assertFalse($gateway->verifyWebhookSignature($rawBody, ['X-Sandbox-Signature' => 'invalid-sig'], ['webhook_secret' => 'sec-1']));
        $validSig = hash_hmac('sha256', $rawBody, 'sec-1');
        $this->assertTrue($gateway->verifyWebhookSignature($rawBody, ['X-Sandbox-Signature' => $validSig], ['webhook_secret' => 'sec-1']));

        // =========================================================================
        // VERIFIKASI KONSISTENSI AKHIR DATABASE LINTAS TENANT & CABANG
        // =========================================================================
        $ctx->withoutScope(function () use ($bookingA1Id, $bookingB1Id, $woA1Id): void {
            // Slot booking Cabang A1 terisi tepat 1 (karena A2 di Bandung & dibatalkan)
            $slotA1 = BookingSlot::withoutGlobalScopes()
                ->where('branch_id', $this->branchA1Jakarta->id)
                ->whereDate('slot_date', '2026-12-22')
                ->firstOrFail();
            $this->assertSame(1, $slotA1->booked_count);

            // Slot booking Cabang A2 kembali 0 setelah booking A2 dibatalkan!
            $slotA2 = BookingSlot::withoutGlobalScopes()
                ->where('branch_id', $this->branchA2Bandung->id)
                ->whereDate('slot_date', '2026-12-28')
                ->firstOrFail();
            $this->assertSame(0, $slotA2->booked_count);

            // Booking A1 berstatus checked_in dan terhubung tepat ke 1 WO
            $this->assertSame(BookingStatus::CheckedIn->value, Booking::withoutGlobalScopes()->find($bookingA1Id)->status);
            $this->assertSame($bookingA1Id, WorkOrder::withoutGlobalScopes()->find($woA1Id)->booking_id);

            // Tenant B tetap utuh dan tidak terpengaruh sama sekali oleh seluruh transaksi Tenant A
            $this->assertSame(BookingStatus::Confirmed->value, Booking::withoutGlobalScopes()->find($bookingB1Id)->status);
        });

        // Verifikasi seluruh tabel Phase 2A s/d 2E aktif penuh
        $this->assertTrue(Schema::hasTable('estimates'));
        $this->assertTrue(Schema::hasTable('mechanic_assignments'));
        $this->assertTrue(Schema::hasTable('spareparts'));
        $this->assertTrue(Schema::hasTable('invoices'));
        $this->assertTrue(Schema::hasTable('quality_controls'));
        $this->assertTrue(Schema::hasTable('notifications'));
        $this->assertTrue(Schema::hasTable('fleet_users'));
    }
}
