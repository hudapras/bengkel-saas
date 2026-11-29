<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Menyuntikkan Correlation ID (X-Correlation-ID) lintas request HTTP, log terstruktur,
 * dan pencatatan telemetri ringan (error rate & slow response > 2 detik).
 */
class CorrelationIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = trim((string) ($request->header('X-Correlation-ID') ?: $request->header('X-Request-ID') ?: ''));
        $correlationId = ($incoming !== '' && preg_match('/^[A-Za-z0-9\-_.]{8,64}$/', $incoming))
            ? $incoming
            : (string) Str::uuid7();

        $request->attributes->set('correlation_id', $correlationId);
        Log::withContext([
            'correlation_id' => $correlationId,
            'http_method' => $request->method(),
            'http_path' => $request->path(),
        ]);

        $startedAt = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);
        $response->headers->set('X-Correlation-ID', $correlationId);

        $this->recordTelemetry($response->getStatusCode(), $elapsedMs);

        return $response;
    }

    private function recordTelemetry(int $statusCode, int $elapsedMs): void
    {
        try {
            $bucket = 'bms:telemetry:'.now()->format('YmdH');
            $data = Cache::get($bucket, [
                'requests_total' => 0,
                'errors_5xx' => 0,
                'slow_requests_gt_2s' => 0,
                'max_duration_ms' => 0,
            ]);

            $data['requests_total'] = (int) ($data['requests_total'] ?? 0) + 1;
            if ($statusCode >= 500) {
                $data['errors_5xx'] = (int) ($data['errors_5xx'] ?? 0) + 1;
            }
            if ($elapsedMs > 2000) {
                $data['slow_requests_gt_2s'] = (int) ($data['slow_requests_gt_2s'] ?? 0) + 1;
            }
            $data['max_duration_ms'] = max((int) ($data['max_duration_ms'] ?? 0), $elapsedMs);

            Cache::put($bucket, $data, now()->addHours(2));
        } catch (Throwable) {
            // Telemetri tidak boleh mengganggu jalur respons utama
        }
    }
}
