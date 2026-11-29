<?php

namespace Tests\Feature\Phase2GH;

use App\Enums\BookingStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\IntegrationOutbox;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\TenantDpSetting;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OutboxWebhookAndPurchasingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakartaA;

    private User $ownerA;

    private User $saJakartaA;

    private User $cashierJakartaA;

    private User $warehouseJakartaA;

    private User $customerUserA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->cashierJakartaA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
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

    public function test_sandbox_payment_gateway_webhook_hmac_deduplication_non_blocking_service_history_outbox_and_po_grn_purchasing(): void
    {
        $ctx = app(TenantContext::class);
        [$customer1, $vehicle1, $vehicle2, $partOli] = $ctx->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0001')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 4567 XYZ')->firstOrFail(),
            Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail(),
        ]);

        // =========================================================================
        // 1. PHASE 2G — PAYMENT GATEWAY SANDBOX CHECKOUT & WEBHOOK HMAC + DEDUPLIKASI
        // =========================================================================
        Sanctum::actingAs($this->ownerA);
        $this->putJson('/api/v1/dp-settings', [
            'dp_mode' => 'mandatory',
            'calculation_type' => 'fixed',
            'fixed_amount' => 120000,
            'percentage_value' => 20,
            'payment_deadline_minutes' => 60,
            'refundable_before_hours' => 24,
        ])->assertOk()->assertJsonMissing(['webhook_secret']); // Secret tidak boleh bocor ke JSON!

        TenantDpSetting::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->update(['webhook_secret' => 'sec-pilot-2026']);

        Sanctum::actingAs($this->customerUserA);
        $bookingId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchJakartaA->id,
            'vehicle_id' => $vehicle1->id,
            'booking_date' => '2026-12-26',
            'booking_time' => '10:00',
            'complaint' => 'Servis berkala & cek kaki-kaki',
        ])->assertCreated()->json('data.id');

        $checkoutRes = $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'payment_method' => 'payment_gateway',
            'amount' => 120000,
        ])->assertCreated();

        $txId = $checkoutRes->json('data.provider_transaction_id');
        $this->assertNotEmpty($txId);
        $this->assertSame('pending', $checkoutRes->json('data.status'));

        // Signature palsu WAJIB ditolak (401 Unauthorized) & tidak mengonfirmasi booking!
        $rawBody = json_encode([
            'event_id' => 'WH-EVT-001',
            'provider_transaction_id' => $txId,
            'status' => 'success',
        ]);
        $this->call('POST', '/api/v1/webhooks/payment-gateway/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => 'forged-signature',
        ], $rawBody)->assertStatus(401);
        $this->assertSame(BookingStatus::WaitingDp->value, Booking::withoutGlobalScopes()->find($bookingId)->status);

        // Signature HMAC valid -> pembayaran berubah menjadi success & Booking otomatis confirmed!
        $validSig = hash_hmac('sha256', $rawBody, 'sec-pilot-2026');
        $this->call('POST', '/api/v1/webhooks/payment-gateway/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $validSig,
        ], $rawBody)->assertOk()->assertJsonPath('data.duplicate', false);

        $this->assertSame(BookingStatus::Confirmed->value, Booking::withoutGlobalScopes()->find($bookingId)->status);
        $this->assertEquals(120000, (float) Booking::withoutGlobalScopes()->find($bookingId)->dp_paid_amount);

        // Pengiriman ulang webhook duplikat (event_id sama) -> diabaikan secara idempoten tanpa menduplikasi saldo!
        $this->call('POST', '/api/v1/webhooks/payment-gateway/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $validSig,
        ], $rawBody)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertEquals(120000, (float) Booking::withoutGlobalScopes()->find($bookingId)->dp_paid_amount);

        // =========================================================================
        // 2. PHASE 2G — SERVICE HISTORY OUTBOX NON-BLOCKING SAAT GANGGUAN & RETRY
        // =========================================================================
        // Setel vehicle2 ke EXT-FAIL-HISTORY untuk menyimulasikan gangguan koneksi Aplikasi Kendaraan
        Vehicle::withoutGlobalScopes()->whereKey($vehicle2->id)->update([
            'external_vehicle_id' => 'EXT-FAIL-HISTORY',
        ]);

        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer1->id,
            'vehicle_id' => $vehicle2->id,
            'odometer' => 41000,
            'complaint' => 'Ganti busi & tune up',
        ])->assertCreated()->json('data.id');

        $v1Id = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'items' => [['item_type' => 'service', 'item_name' => 'Tune Up Mesin', 'qty' => 1, 'unit_price' => 250000, 'tax_rate' => 0]],
        ])->assertCreated()->json('data.versions.0.id');

        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", ['decision' => 'approved'])->assertOk();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::Qc->value])->assertOk();
        $this->postJson("/api/v1/work-orders/{$woId}/qc", [
            'result' => 'passed',
            'odometer_out' => 41005,
            'items' => [['item_name' => 'Pemeriksaan akhir mesin', 'status' => 'pass']],
        ])->assertCreated();

        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$invId}/payments", ['payment_method' => 'cash', 'amount' => 250000])->assertCreated();

        // Meskipun Aplikasi Kendaraan melempar error gangguan (EXT-FAIL-HISTORY),
        // penyelesaian Work Order TIDAK BOLEH gagal -> WO tetap completed & outbox berstatus retrying!
        $this->postJson("/api/v1/work-orders/{$woId}/handover", [
            'receiver_name' => 'Andi Pratama',
            'odometer_out' => 41005,
        ])->assertOk()->assertJsonPath('data.status', WorkOrderStatus::Completed->value);

        $outbox = IntegrationOutbox::withoutGlobalScopes()->where('work_order_id', $woId)->firstOrFail();
        $this->assertSame('retrying', $outbox->status);
        $this->assertSame(1, $outbox->attempts);

        // Pulihkan external_vehicle_id lalu jalankan retry outbox -> kini berstatus synced!
        Vehicle::withoutGlobalScopes()->whereKey($vehicle2->id)->update(['external_vehicle_id' => 'EXT-VEH-BMJ-002']);
        $outboxPayload = $outbox->payload;
        $outboxPayload['external_vehicle_id'] = 'EXT-VEH-BMJ-002';
        $outbox->update(['payload' => $outboxPayload, 'external_vehicle_id' => 'EXT-VEH-BMJ-002']);

        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/integrations/outbox/{$outbox->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'synced');

        // =========================================================================
        // 3. PHASE 2H — PURCHASING (SUPPLIER, PO & PENERIMAAN BARANG GRN BERTAHAP/PENUH)
        // =========================================================================
        Sanctum::actingAs($this->warehouseJakartaA);
        $supplierId = $this->postJson('/api/v1/suppliers', [
            'code' => 'SUP-ASTRA',
            'name' => 'PT Astra Otoparts Distribusi',
            'payment_term_days' => 30,
        ])->assertCreated()->json('data.id');

        // Stok awal OLI-5W30-4L di Jakarta = 20 galon @ HPP Rp 310.000
        $poRes = $this->postJson('/api/v1/purchase-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'supplier_id' => $supplierId,
            'tax_rate' => 11,
            'items' => [
                ['sparepart_id' => $partOli->id, 'qty_ordered' => 10, 'unit_cost' => 340000],
            ],
        ])->assertCreated();

        $poId = $poRes->json('data.id');
        $poItemId = $poRes->json('data.items.0.id');

        // Penerimaan bertahap pertama (4 galon) -> PO berstatus partially_received, stok menjadi 24!
        $this->postJson("/api/v1/purchase-orders/{$poId}/receive", [
            'delivery_note_number' => 'SJ-001',
            'items' => [
                ['purchase_order_item_id' => $poItemId, 'qty_received' => 4, 'unit_cost' => 340000],
            ],
        ])->assertCreated()->assertJsonPath('data.purchase_order.status', 'partially_received');

        $invAfterPartial = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchJakartaA->id)
            ->where('sparepart_id', $partOli->id)
            ->firstOrFail();
        $this->assertEquals(24, (float) $invAfterPartial->qty_on_hand);
        // HPP rata-rata tertimbang: ((20 * 310.000) + (4 * 340.000)) / 24 = 7.560.000 / 24 = Rp 315.000!
        $this->assertEquals(315000, (float) $invAfterPartial->average_cost);

        // Percobaan menerima melebihi sisa pesanan (sisa 6, dikirim 7) WAJIB ditolak (422)!
        $this->postJson("/api/v1/purchase-orders/{$poId}/receive", [
            'items' => [
                ['purchase_order_item_id' => $poItemId, 'qty_received' => 7, 'unit_cost' => 340000],
            ],
        ])->assertStatus(422);

        // Penerimaan sisa (6 galon) -> PO berstatus received penuh, stok menjadi 30 galon!
        $this->postJson("/api/v1/purchase-orders/{$poId}/receive", [
            'delivery_note_number' => 'SJ-002',
            'items' => [
                ['purchase_order_item_id' => $poItemId, 'qty_received' => 6, 'unit_cost' => 340000],
            ],
        ])->assertCreated()->assertJsonPath('data.purchase_order.status', 'received');

        $this->assertEquals(30, (float) $invAfterPartial->fresh()->qty_on_hand);

        // Verifikasi halaman Web iOS Liquid Glass Purchasing & Integration Monitoring
        $this->actingAs($this->ownerA)->get('/purchasing')->assertOk()->assertSeeText('Manajemen Pembelian Barang');
        $this->actingAs($this->ownerA)->get("/purchasing/orders/{$poId}")->assertOk()->assertSeeText('SJ-001');
        $this->actingAs($this->ownerA)->get('/integrations')->assertOk()->assertSeeText('Outbox Pengiriman Riwayat Servis');
    }
}
