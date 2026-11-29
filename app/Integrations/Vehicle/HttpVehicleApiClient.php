<?php

namespace App\Integrations\Vehicle;

use App\Contracts\VehicleIntegrationInterface;
use App\Models\Tenant;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HTTP API Client untuk komunikasi REST + OAuth2 Client Credentials Bearer Token
 * ke Aplikasi Manajemen Kendaraan dengan caching token aman & propagasi X-Correlation-ID.
 */
class HttpVehicleApiClient implements VehicleIntegrationInterface
{
    public function providerName(): string
    {
        return 'external_vehicle_http_api';
    }

    public function searchVehicles(Tenant $tenant, string $keyword): array
    {
        $response = $this->client($tenant)->get('/vehicles', ['q' => $keyword])->throw();

        return (array) ($response->json('data') ?? []);
    }

    public function getVehicleDetail(Tenant $tenant, string $externalVehicleId): ?array
    {
        $response = $this->client($tenant)->get('/vehicles/'.urlencode($externalVehicleId));
        if ($response->status() === 404) {
            return null;
        }

        $response->throw();

        return (array) $response->json('data');
    }

    public function registerVehicleRequest(Tenant $tenant, array $payload): array
    {
        $response = $this->client($tenant)->post('/vehicles/register-requests', $payload)->throw();

        return (array) $response->json('data');
    }

    public function updateOdometerRequest(Tenant $tenant, string $externalVehicleId, int $odometer): array
    {
        $response = $this->client($tenant)
            ->post('/vehicles/'.urlencode($externalVehicleId).'/odometer-requests', [
                'odometer' => $odometer,
            ])->throw();

        return (array) $response->json('data');
    }

    public function pushServiceHistory(Tenant $tenant, array $payload): array
    {
        $extId = urlencode((string) ($payload['external_vehicle_id'] ?? 'unlinked'));
        $response = $this->client($tenant)
            ->post("/vehicles/{$extId}/service-histories", $payload)
            ->throw();

        return (array) $response->json('data');
    }

    private function client(Tenant $tenant): PendingRequest
    {
        $baseUrl = rtrim((string) config('bms.vehicle_integration.base_url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('URL API Aplikasi Kendaraan belum dikonfigurasi (VEHICLE_APP_BASE_URL kosong).');
        }

        $headers = [
            'X-Workshop-Tenant-UUID' => $tenant->uuid,
        ];

        $correlationId = request()?->attributes->get('correlation_id');
        if (is_string($correlationId) && $correlationId !== '') {
            $headers['X-Correlation-ID'] = $correlationId;
        }

        $req = Http::baseUrl($baseUrl)
            ->timeout((int) config('bms.vehicle_integration.timeout_seconds', 10))
            ->acceptJson()
            ->withHeaders($headers);

        $bearerToken = $this->resolveOAuthBearerToken();
        if ($bearerToken !== null) {
            $req = $req->withToken($bearerToken);
        }

        return $req;
    }

    private function resolveOAuthBearerToken(): ?string
    {
        $tokenUrl = trim((string) config('bms.vehicle_integration.oauth.token_url', ''));
        $clientId = trim((string) config('bms.vehicle_integration.oauth.client_id', ''));
        $clientSecret = trim((string) config('bms.vehicle_integration.oauth.client_secret', ''));

        if ($tokenUrl === '' || $clientId === '' || $clientSecret === '') {
            return null;
        }

        $cacheKey = 'bms:oauth:vehicle_app:'.sha1($tokenUrl.'|'.$clientId);

        /** @var string|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $resp = Http::asForm()
            ->timeout((int) config('bms.vehicle_integration.timeout_seconds', 10))
            ->acceptJson()
            ->post($tokenUrl, [
                'grant_type' => 'client_credentials',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'scope' => (string) config('bms.vehicle_integration.oauth.scopes', 'vehicles:read vehicles:write odometer:write'),
            ])
            ->throw();

        $accessToken = trim((string) $resp->json('access_token', ''));
        if ($accessToken === '') {
            throw new RuntimeException('Token endpoint OAuth2 Aplikasi Kendaraan tidak mengembalikan access_token yang sah.');
        }

        $expiresIn = max(60, (int) $resp->json('expires_in', 3600) - 60);
        Cache::put($cacheKey, $accessToken, now()->addSeconds($expiresIn));

        return $accessToken;
    }
}
