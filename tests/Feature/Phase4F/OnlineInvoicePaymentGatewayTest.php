<?php

namespace Tests\Feature\Phase4F;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\WorkOrderStatus;
use App\Integrations\Payment\SandboxPaymentGatewayProvider;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantDpSetting;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OnlineInvoicePaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakarta;

    private User $ownerA;

    private User $saJakartaA;

    private User $cashierJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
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

    public function test_phase4f_shared_gateway_partial_and_full_online_invoice_payments_invalid_signature_duplicate_expired_failed_late_overpayment_refund_and_network_error(): void
    {
        // Pastikan menggunakan konektor PaymentGatewayInterface yang SAMA dengan DP Booking!
        $gateway = app(SandboxPaymentGatewayProvider::class);
        $this->assertInstanceOf(PaymentGatewayInterface::class, $gateway);

        $webhookSecret = 'whsec-inv-online-phase4f';
        TenantDpSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $this->tenantA->id],
            [
                'dp_mode' => 'optional',
                'calculation_type' => 'fixed',
                'fixed_amount' => 100000,
                'sandbox_gateway_enabled' => true,
                'webhook_secret' => $webhookSecret,
            ]
        );

        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('customer_id', $cust->id)->firstOrFail();
        $custRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'customer')->firstOrFail();
        $customerUser = User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'customer_id' => $cust->id,
            'name' => $cust->name,
            'email' => 'pelanggan.onlinepay@demo.test',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        $customerUser->roles()->sync([$custRole->id]);

        // 1. Terbitkan Invoice sebesar Rp 1.000.000
        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 45000,
            'complaint' => 'Servis berkala & uji pembayaran invoice online',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woId}/items", [
            'item_type' => 'service',
            'item_name' => 'Paket Tune Up Lengkap',
            'qty' => 1,
            'unit_price' => 1000000,
            'tax_rate' => 0,
        ])->assertCreated();

        $verId = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [])->assertCreated()->json('data.versions.0.id');
        $this->postJson("/api/v1/estimate-versions/{$verId}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => $cust->name,
            'notes' => 'Setuju',
        ])->assertOk();
        $this->postJson("/api/v1/work-orders/{$woId}/transition", ['status' => WorkOrderStatus::InProgress->value])->assertOk();

        Sanctum::actingAs($this->cashierJakartaA);
        $invId = $this->postJson("/api/v1/work-orders/{$woId}/invoices")->assertCreated()->json('data.id');

        // 2. Uji Error Jaringan Provider -> rollback bersih (422 / 502) tanpa meninggalkan baris Payment korup!
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/invoices/{$invId}/online-payments", [
            'amount' => 400000,
            'idempotency_key' => 'IDEM-INV-NETERR-001',
            'simulate_network_error' => true,
        ])->assertStatus(422);
        $this->assertSame(0, Payment::withoutGlobalScopes()->where('invoice_id', $invId)->count());

        // 3. Sesi 1 (Gagal / Failed) & Sesi 2 (Kedaluwarsa / Expired) -> saldo invoice tetap Rp 1.000.000!
        $failedTx = $this->postJson("/api/v1/invoices/{$invId}/online-payments", [
            'amount' => 300000,
            'idempotency_key' => 'IDEM-INV-FAIL-001',
        ])->assertCreated()->json('data');
        $this->assertStringNotContainsString($webhookSecret, json_encode($failedTx));

        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-FAIL-1',
            'provider_transaction_id' => $failedTx['provider_transaction_id'],
            'status' => 'failed',
        ], $webhookSecret)->assertOk();

        $expTx = $this->postJson("/api/v1/invoices/{$invId}/online-payments", [
            'amount' => 300000,
            'idempotency_key' => 'IDEM-INV-EXP-001',
        ])->assertCreated()->json('data');

        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-EXP-1',
            'provider_transaction_id' => $expTx['provider_transaction_id'],
            'status' => 'expired',
        ], $webhookSecret)->assertOk();

        $this->assertDatabaseHas('invoices', [
            'id' => $invId,
            'balance_due' => 1000000.00,
            'status' => 'issued',
        ]);

        // 4. Pembayaran Online Parsial Rp 400.000 + Uji Signature Tidak Sah (401) + Uji Webhook Duplikat!
        $partialTx = $this->postJson("/api/v1/invoices/{$invId}/online-payments", [
            'amount' => 400000,
            'idempotency_key' => 'IDEM-INV-PARTIAL-001',
        ])->assertCreated()->json('data');

        // Idempotency request checkout ulang -> mengembalikan payment_id yang sama!
        $partialDup = $this->postJson("/api/v1/invoices/{$invId}/online-payments", [
            'amount' => 400000,
            'idempotency_key' => 'IDEM-INV-PARTIAL-001',
        ])->assertCreated()->json('data');
        $this->assertSame($partialTx['payment_id'], $partialDup['payment_id']);

        // Signature salah -> 401!
        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-BADSIG',
            'provider_transaction_id' => $partialTx['provider_transaction_id'],
            'status' => 'success',
        ], 'wrong-secret')->assertStatus(401);

        // Signature benar -> invoice menjadi partially_paid, balance_due = Rp 600.000
        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-PARTIAL-OK',
            'provider_transaction_id' => $partialTx['provider_transaction_id'],
            'status' => 'success',
        ], $webhookSecret)->assertOk();

        // Kirim ulang webhook duplikat (baik event_id sama maupun event_id berbeda untuk transaksi sama) -> TIDAK menggandakan bayar!
        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-PARTIAL-OK',
            'provider_transaction_id' => $partialTx['provider_transaction_id'],
            'status' => 'success',
        ], $webhookSecret)->assertOk()->assertJsonPath('data.duplicate', true);

        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-PARTIAL-REPEAT-2',
            'provider_transaction_id' => $partialTx['provider_transaction_id'],
            'status' => 'success',
        ], $webhookSecret)->assertOk()->assertJsonPath('data.duplicate', true);

        $this->assertDatabaseHas('invoices', [
            'id' => $invId,
            'paid_amount' => 400000.00,
            'balance_due' => 600000.00,
            'status' => 'partially_paid',
        ]);

        // 5. Uji Pembayaran Terlambat Setelah Invoice Lunas:
        // Pelanggan membuka sesi online Rp 600.000, lalu melunasi tunai di kasir Rp 600.000 lebih dulu, kemudian webhook online Rp 600.000 masuk!
        $secondOnlineTx = $this->postJson("/api/v1/invoices/{$invId}/online-payments", [
            'amount' => 600000,
            'idempotency_key' => 'IDEM-INV-LATE-002',
        ])->assertCreated()->json('data');

        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/invoices/{$invId}/payments", [
            'payment_method' => 'cash',
            'amount' => 600000,
            'idempotency_key' => 'IDEM-CASH-SETTLE-001',
        ])->assertCreated();

        $this->assertDatabaseHas('invoices', [
            'id' => $invId,
            'paid_amount' => 1000000.00,
            'balance_due' => 0.00,
            'status' => 'paid',
        ]);

        // Webhook online Rp 600.000 datang terlambat -> wajib tercatat sebagai overpayment_amount Rp 600.000!
        $this->sendGatewayWebhook([
            'event_id' => 'EVT-INV-LATE-SUCCESS',
            'provider_transaction_id' => $secondOnlineTx['provider_transaction_id'],
            'status' => 'success',
        ], $webhookSecret)->assertOk();

        $this->assertDatabaseHas('invoices', [
            'id' => $invId,
            'paid_amount' => 1000000.00,
            'overpayment_amount' => 600000.00,
            'balance_due' => 0.00,
            'status' => 'paid',
        ]);

        // 6. Refund pembayaran online Rp 600.000 melalui konektor gateway -> overpayment kembali Rp 0 dan invoice tetap lunas!
        Sanctum::actingAs($this->cashierJakartaA);
        $this->postJson("/api/v1/invoice-payments/{$secondOnlineTx['payment_id']}/refund", [
            'amount' => 600000,
            'refund_method' => 'payment_gateway',
            'reason' => 'Pengembalian dana pembayaran ganda akibat webhook masuk setelah pelunasan kasir.',
        ])->assertCreated();

        $this->assertDatabaseHas('invoices', [
            'id' => $invId,
            'paid_amount' => 1000000.00,
            'overpayment_amount' => 0.00,
            'balance_due' => 0.00,
            'status' => 'paid',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payloadArray
     */
    private function sendGatewayWebhook(array $payloadArray, string $secret): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($payloadArray, JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', $raw, $secret);

        return $this->call('POST', '/api/v1/webhooks/payment-gateway/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $sig,
        ], $raw);
    }
}
