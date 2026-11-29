<?php

namespace Tests\Feature\Phase2D;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class InvoiceDpAllocationAndVoidReissueTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakartaA;

    private User $saJakartaA;

    private User $cashierJakartaA;

    private User $managerJakartaA;

    private User $customerUserA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->managerJakartaA = User::query()->where('email', 'manager@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();

        $this->branchJakartaA = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('branch_code', 'JKT-SLT')
                ->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_invoice_dp_allocation_void_and_reissue_partial_overpayment_refund_and_manager_credit_tempo(): void
    {
        [$customer, $vehicle1, $vehicle2] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0001')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 4567 XYZ')->firstOrFail(),
        ]);

        // 1. Booking dengan pembayaran DP Tunai Rp 150.000 -> konversi WO -> Estimasi Rp 777.000 disetujui
        Sanctum::actingAs($this->saJakartaA);
        $bookingId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle1->id,
            'booking_date' => '2026-12-25',
            'booking_time' => '09:00',
            'complaint' => 'Servis berkala & tune up',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->cashierJakartaA);
        $dpPaymentId = $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'payment_method' => 'cash',
            'amount' => 150000,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'booking_id' => $bookingId,
        ])->assertCreated()->json('data.id');

        $v1Id = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'items' => [
                ['item_type' => 'service', 'item_name' => 'Paket Tune Up Lengkap', 'qty' => 1, 'unit_price' => 700000, 'tax_rate' => 11],
            ],
        ])->assertCreated()->json('data.versions.0.id');

        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", ['decision' => 'approved'])->assertOk();

        // 2. ATURAN WAJIB #9: Terbitkan Invoice -> DP Rp 150.000 otomatis teralokasi ke Invoice (grand_total 777.000 -> balance_due 627.000)!
        Sanctum::actingAs($this->cashierJakartaA);
        $inv1Res = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated();
        $inv1Id = $inv1Res->json('data.id');
        $this->assertEquals(777000, $inv1Res->json('data.grand_total'));
        $this->assertEquals(150000, $inv1Res->json('data.dp_allocated_amount'));
        $this->assertEquals(627000, $inv1Res->json('data.balance_due'));
        $this->assertSame('partially_paid', $inv1Res->json('data.status'));

        // Selama DP sudah dialokasikan ke Invoice, percobaan refund DP dari Booking WAJIB DITOLAK (422)!
        $this->postJson("/api/v1/booking-payments/{$dpPaymentId}/refund", [
            'amount' => 150000,
            'refund_method' => 'cash',
            'reason' => 'Coba tarik DP yang sudah masuk invoice',
        ])->assertStatus(422);

        // 3. ATURAN WAJIB #7: Larangan hapus permanen Invoice + Void & Reissue dengan alasan wajib!
        $inv1Model = Invoice::withoutGlobalScopes()->findOrFail($inv1Id);
        try {
            $inv1Model->delete();
            $this->fail('Invoice seharusnya dilarang dihapus permanen.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Void & Reissue', $e->getMessage());
        }

        $voidRes = $this->postJson("/api/v1/invoices/{$inv1Id}/void", [
            'reason' => 'Koreksi nama keterangan di tagihan',
            'reissue' => true,
        ])->assertOk();

        $this->assertSame('voided', $voidRes->json('data.voided_invoice.status'));
        $inv2Id = $voidRes->json('data.reissued_invoice.id');
        $this->assertSame($inv1Id, $voidRes->json('data.reissued_invoice.replaces_invoice_id'));
        // DP Rp 150.000 otomatis kembali dan langsung teralokasi ulang ke Invoice pengganti!
        $this->assertEquals(150000, $voidRes->json('data.reissued_invoice.dp_allocated_amount'));
        $this->assertEquals(627000, $voidRes->json('data.reissued_invoice.balance_due'));

        // 4. Pembayaran Bertahap (Rp 300.000) -> Pelunasan Lebih Bayar (Rp 350.000) + Idempotency-Key + Refund Kembalian Rp 23.000!
        $this->postJson("/api/v1/invoices/{$inv2Id}/payments", [
            'payment_method' => 'qris',
            'amount' => 300000,
        ])->assertCreated()->assertJsonPath('data.invoice.balance_due', 327000);

        $pay2Res = $this->withHeader('Idempotency-Key', 'INV-PAY-FINAL-01')
            ->postJson("/api/v1/invoices/{$inv2Id}/payments", [
                'payment_method' => 'cash',
                'amount' => 350000,
            ])->assertCreated();

        $pay2Id = $pay2Res->json('data.payment_id');
        $this->assertEquals(23000, $pay2Res->json('data.overpayment_amount'));
        $this->assertEquals(0, $pay2Res->json('data.invoice.balance_due'));
        $this->assertSame('paid', $pay2Res->json('data.invoice.status'));

        // Pengiriman ulang Idempotency-Key yang sama mengembalikan payment_id yang sama
        $dupPayId = $this->withHeader('Idempotency-Key', 'INV-PAY-FINAL-01')
            ->postJson("/api/v1/invoices/{$inv2Id}/payments", [
                'payment_method' => 'cash',
                'amount' => 350000,
            ])->json('data.payment_id');
        $this->assertSame($pay2Id, $dupPayId);
        $this->flushHeaders();

        // Refund kelebihan bayar Rp 23.000 -> Invoice tetap Lunas (balance_due = 0, overpayment_amount = 0)!
        $refRes = $this->postJson("/api/v1/invoice-payments/{$pay2Id}/refund", [
            'amount' => 23000,
            'refund_method' => 'cash',
            'reason' => 'Pengembalian kelebihan uang tunai pelanggan',
        ])->assertCreated();
        $this->assertEquals(0, $refRes->json('data.invoice.overpayment_amount'));
        $this->assertEquals(0, $refRes->json('data.invoice.balance_due'));
        $this->assertTrue(WorkOrder::withoutGlobalScopes()->find($woId)->invoice_settled_or_credit_approved);

        // 5. ATURAN WAJIB #8: Pembayaran Tempo (Credit) ditolak untuk Kasir (403) dan HANYA diizinkan untuk Manager/Owner!
        Sanctum::actingAs($this->saJakartaA);
        $woTempoId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle2->id,
            'complaint' => 'Servis berkala tempo',
        ])->assertCreated()->json('data.id');

        $vTempoId = $this->postJson("/api/v1/work-orders/{$woTempoId}/estimates", [
            'items' => [['item_type' => 'service', 'item_name' => 'Servis Ringan', 'qty' => 1, 'unit_price' => 200000, 'tax_rate' => 11]],
        ])->assertCreated()->json('data.versions.0.id');

        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$vTempoId}/decide", ['decision' => 'approved'])->assertOk();

        Sanctum::actingAs($this->cashierJakartaA);
        $invTempoId = $this->postJson("/api/v1/work-orders/{$woTempoId}/invoices")->assertCreated()->json('data.id');

        // Kasir DILARANG menyetujui tempo!
        $this->postJson("/api/v1/invoices/{$invTempoId}/approve-credit", [
            'due_date' => '2027-01-25',
        ])->assertForbidden();

        // Manager menyetujui tempo -> WO memenuhi syarat invoice_settled_or_credit_approved = true!
        Sanctum::actingAs($this->managerJakartaA);
        $this->postJson("/api/v1/invoices/{$invTempoId}/approve-credit", [
            'due_date' => '2027-01-25',
            'notes' => 'Disetujui Manager 30 hari',
        ])->assertOk()->assertJsonPath('data.status', 'credit_approved');

        $this->assertTrue(WorkOrder::withoutGlobalScopes()->find($woTempoId)->invoice_settled_or_credit_approved);

        // Verifikasi halaman Web Kasir, Cetak A4, & Cetak Struk Termal
        $this->actingAs($this->cashierJakartaA)->get('/invoices')->assertOk();
        $this->actingAs($this->cashierJakartaA)->get("/invoices/{$inv2Id}")->assertOk();
        $this->actingAs($this->cashierJakartaA)->get("/invoices/{$inv2Id}/print-a4")->assertOk()->assertSeeText('INVOICE SERVIS');
        $this->actingAs($this->cashierJakartaA)->get("/invoices/{$inv2Id}/print-thermal")->assertOk()->assertSeeText('Struk 80mm');
    }
}
