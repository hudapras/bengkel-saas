<?php

namespace Tests\Feature\Phase4E;

use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsAppOutboundMessage;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppAdapterQueueAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private User $ownerA;

    private User $saJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase4e_credentials_never_leak_queue_honest_status_idempotency_bounded_retry_rejected_template_and_webhook_opt_out(): void
    {
        Sanctum::actingAs($this->ownerA);

        // 1. Simpan kredensial di server -> pastikan TIDAK PERNAH bocor ke respons JSON API/Flutter!
        $secretWebhook = 'whsec-super-secret-phase4e';
        $secretToken = 'wa-cloud-secret-token-xyz';

        $settingsResp = $this->putJson('/api/v1/whatsapp/settings', [
            'provider' => 'sandbox',
            'is_enabled' => true,
            'is_production_approved' => false,
            'api_token' => $secretToken,
            'webhook_secret' => $secretWebhook,
            'default_max_attempts' => 2,
        ])->assertOk();

        $rawJson = $settingsResp->getContent();
        $this->assertStringNotContainsString($secretToken, $rawJson);
        $this->assertStringNotContainsString($secretWebhook, $rawJson);

        $getSettings = $this->getJson('/api/v1/whatsapp/settings')->assertOk();
        $this->assertStringNotContainsString($secretToken, $getSettings->getContent());
        $this->assertTrue((bool) $getSettings->json('data.credentials_configured.has_api_token'));

        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $cust->update(['phone' => '081299887766', 'communication_opt_in' => true]);

        // 2. Uji Kejujuran Status Awal ('queued', BUKAN langsung 'sent') saat Queue ditahan + Idempotency-Key!
        Queue::fake();

        Sanctum::actingAs($this->saJakartaA);
        $msg1 = $this->postJson('/api/v1/whatsapp/messages', [
            'customer_id' => $cust->id,
            'event_type' => 'ready_for_pickup',
            'recipient_phone' => $cust->phone,
            'rendered_body' => 'Kendaraan Anda siap diambil.',
            'idempotency_key' => 'IDEM-WA-PICKUP-001',
        ])->assertCreated()->json('data');

        $this->assertSame('queued', $msg1['status']);
        $this->assertNull($msg1['provider_message_id']);
        Queue::assertPushed(SendWhatsAppMessageJob::class, 1);

        // Kirim ulang dengan idempotency_key sama -> tidak membuat baris/job ganda!
        $msgDup = $this->postJson('/api/v1/whatsapp/messages', [
            'customer_id' => $cust->id,
            'event_type' => 'ready_for_pickup',
            'recipient_phone' => $cust->phone,
            'rendered_body' => 'Kendaraan Anda siap diambil.',
            'idempotency_key' => 'IDEM-WA-PICKUP-001',
        ])->assertCreated()->json('data');
        $this->assertSame($msg1['id'], $msgDup['id']);
        Queue::assertPushed(SendWhatsAppMessageJob::class, 1);

        // Jalankan worker job -> baru berubah menjadi 'sent' setelah provider mengonfirmasi!
        app(\App\Services\Notification\WhatsAppIntegrationService::class)->attemptDelivery($msg1['id']);
        $sentMsg = WhatsAppOutboundMessage::withoutGlobalScopes()->findOrFail($msg1['id']);
        $this->assertSame('sent', $sentMsg->status);
        $this->assertNotNull($sentMsg->provider_message_id);

        // 3. Uji Webhook HMAC-SHA256: signature salah -> 401; signature sah -> delivered -> read; duplikat diabaikan!
        $invalidPayload = json_encode([
            'event_id' => 'EVT-WA-BAD-1',
            'provider_message_id' => $sentMsg->provider_message_id,
            'status' => 'delivered',
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/v1/webhooks/whatsapp/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WHATSAPP_SIGNATURE' => 'signature-palsu',
        ], $invalidPayload)->assertStatus(401);

        $deliveredPayload = json_encode([
            'event_id' => 'EVT-WA-DELIV-1',
            'provider_message_id' => $sentMsg->provider_message_id,
            'status' => 'delivered',
        ], JSON_THROW_ON_ERROR);
        $validSig = hash_hmac('sha256', $deliveredPayload, $secretWebhook);

        $this->call('POST', '/api/v1/webhooks/whatsapp/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WHATSAPP_SIGNATURE' => $validSig,
        ], $deliveredPayload)->assertOk()->assertJsonPath('data.message_status', 'delivered');

        // Kirim ulang event_id sama -> duplicate = true
        $this->call('POST', '/api/v1/webhooks/whatsapp/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WHATSAPP_SIGNATURE' => $validSig,
        ], $deliveredPayload)->assertOk()->assertJsonPath('data.duplicate', true);

        // Update ke 'read'
        $readPayload = json_encode([
            'event_id' => 'EVT-WA-READ-1',
            'provider_message_id' => $sentMsg->provider_message_id,
            'status' => 'read',
        ], JSON_THROW_ON_ERROR);
        $readSig = hash_hmac('sha256', $readPayload, $secretWebhook);
        $this->call('POST', '/api/v1/webhooks/whatsapp/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WHATSAPP_SIGNATURE' => $readSig,
        ], $readPayload)->assertOk()->assertJsonPath('data.message_status', 'read');

        // 4. Uji Template Ditolak ('rejected') & Bounded Retry Kegagalan Provider (tanpa infinite loop!)
        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/v1/whatsapp/templates', [
            'template_code' => 'bms_rejected_tpl_id',
            'event_type' => 'invoice_issued',
            'body_template' => 'Template ditolak Meta',
            'approval_status' => 'rejected',
            'is_active' => true,
        ])->assertCreated();

        $rejMsg = $this->postJson('/api/v1/whatsapp/messages', [
            'customer_id' => $cust->id,
            'event_type' => 'invoice_issued',
            'template_code' => 'bms_rejected_tpl_id',
            'recipient_phone' => $cust->phone,
            'rendered_body' => 'Tes template ditolak',
            'idempotency_key' => 'IDEM-WA-REJ-001',
            'dispatch_now' => false,
        ])->assertCreated()->json('data');

        $afterRej = app(\App\Services\Notification\WhatsAppIntegrationService::class)->attemptDelivery($rejMsg['id']);
        $this->assertSame('failed', $afterRej->status);
        $this->assertStringContainsString('rejected', (string) $afterRej->last_error);

        // Simulasi kegagalan jaringan dengan max_attempts = 2 -> percobaan 1 masih queued, percobaan 2 berhenti failed!
        $failMsg = $this->postJson('/api/v1/whatsapp/messages', [
            'customer_id' => $cust->id,
            'event_type' => 'booking_confirmed',
            'recipient_phone' => $cust->phone,
            'rendered_body' => 'Tes retry terbatas',
            'idempotency_key' => 'IDEM-WA-FAIL-BOUNDED-001',
            'max_attempts' => 2,
            'simulate_provider_failure' => true,
            'dispatch_now' => false,
        ])->assertCreated()->json('data');

        $try1 = app(\App\Services\Notification\WhatsAppIntegrationService::class)->attemptDelivery($failMsg['id']);
        $this->assertSame('queued', $try1->status);
        $this->assertSame(1, $try1->attempts);

        $try2 = app(\App\Services\Notification\WhatsAppIntegrationService::class)->attemptDelivery($failMsg['id']);
        $this->assertSame('failed', $try2->status);
        $this->assertSame(2, $try2->attempts);

        // 5. Uji Webhook Opt-Out Pelanggan ('BERHENTI') -> memblokir pengiriman berikutnya!
        $optOutPayload = json_encode([
            'event_id' => 'EVT-WA-OPTOUT-1',
            'tenant_id' => $this->tenantA->id,
            'from_phone' => '6281299887766',
            'inbound_text' => 'BERHENTI',
        ], JSON_THROW_ON_ERROR);
        $optOutSig = hash_hmac('sha256', $optOutPayload, $secretWebhook);
        $this->call('POST', '/api/v1/webhooks/whatsapp/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WHATSAPP_SIGNATURE' => $optOutSig,
        ], $optOutPayload)->assertOk()->assertJsonPath('data.opted_out', true);

        $this->assertFalse((bool) $cust->fresh()->communication_opt_in);

        // Pengiriman baru ke pelanggan opt-out wajib ditolak (422)!
        $this->postJson('/api/v1/whatsapp/messages', [
            'customer_id' => $cust->id,
            'event_type' => 'service_reminder',
            'recipient_phone' => $cust->phone,
            'rendered_body' => 'Tidak boleh terkirim',
            'idempotency_key' => 'IDEM-WA-BLOCKED-OPTOUT',
        ])->assertStatus(422);
    }
}
