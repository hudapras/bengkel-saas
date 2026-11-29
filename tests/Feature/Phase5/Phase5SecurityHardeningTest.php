<?php

namespace Tests\Feature\Phase5;

use App\Integrations\Vehicle\HttpVehicleApiClient;
use App\Models\Tenant;
use App\Models\TenantDpSetting;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase5SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private User $ownerA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase5b_security_headers_token_expiration_logout_all_webhook_replay_window_and_oauth2_client_credentials(): void
    {
        // 1. Verifikasi HTTP Security Headers terpasang pada respons Web & API
        $webResp = $this->get('/login');
        $webResp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $webResp->assertHeader('X-Content-Type-Options', 'nosniff');
        $webResp->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // 2. Verifikasi Sanctum token expiration tidak lagi tak terbatas (null)
        $this->assertNotNull(config('sanctum.expiration'));
        $this->assertGreaterThan(0, (int) config('sanctum.expiration'));

        // 3. Verifikasi endpoint logout-all mencabut seluruh token aktif perangkat pengguna
        $this->ownerA->createToken('device-1');
        $this->ownerA->createToken('device-2');
        $this->assertSame(2, $this->ownerA->tokens()->count());

        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/v1/auth/logout-all')
            ->assertOk()
            ->assertJsonPath('data.revoked_tokens_count', 2);
        $this->assertSame(0, $this->ownerA->tokens()->count());

        // 4. Verifikasi anti-replay webhook (timestamp > 5 menit lalu WAJIB ditolak 401 meski signature HMAC benar!)
        $secret = 'whsec-replay-test-5b';
        TenantDpSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $this->tenantA->id],
            [
                'dp_mode' => 'optional',
                'calculation_type' => 'fixed',
                'fixed_amount' => 100000,
                'sandbox_gateway_enabled' => true,
                'webhook_secret' => $secret,
            ]
        );

        $stalePayload = json_encode([
            'event_id' => 'EVT-STALE-1',
            'provider_transaction_id' => 'SBX-INV-STALE001',
            'status' => 'success',
        ], JSON_THROW_ON_ERROR);
        $staleSig = hash_hmac('sha256', $stalePayload, $secret);

        $this->call('POST', '/api/v1/webhooks/payment-gateway/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $staleSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) (time() - 900), // 15 menit lalu -> replay ditolak!
        ], $stalePayload)->assertStatus(401);

        // 5. Verifikasi OAuth2 Client Credentials Token Exchange & Caching di HttpVehicleApiClient
        config()->set('bms.vehicle_integration.base_url', 'https://vehicle-api.example.test');
        config()->set('bms.vehicle_integration.oauth.token_url', 'https://auth.example.test/oauth/token');
        config()->set('bms.vehicle_integration.oauth.client_id', 'bms-client-id');
        config()->set('bms.vehicle_integration.oauth.client_secret', 'bms-client-secret');

        Http::fake([
            'https://auth.example.test/oauth/token' => Http::response([
                'access_token' => 'oauth-token-phase5b',
                'expires_in' => 3600,
            ], 200),
            'https://vehicle-api.example.test/vehicles*' => Http::response([
                'data' => [['external_id' => 'EXT-101', 'plate_number' => 'B 5555 SEC']],
            ], 200),
        ]);

        $client = app(HttpVehicleApiClient::class);
        $res1 = $client->searchVehicles($this->tenantA, 'B 5555');
        $res2 = $client->searchVehicles($this->tenantA, 'B 5555');

        $this->assertCount(1, $res1);
        $this->assertCount(1, $res2);
        // Token endpoint dipanggil hanya 1 kali (di-cache) untuk 2 panggilan API!
        Http::assertSentCount(3);
    }
}
