<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Observability\SystemObservabilityService;
use Illuminate\Http\JsonResponse;

class HealthCheckApiController extends ApiController
{
    public function __construct(
        private readonly SystemObservabilityService $observabilityService,
    ) {}

    public function show(): JsonResponse
    {
        $health = $this->observabilityService->safeHealthCheck();
        $code = $health['status'] === 'ok' ? 200 : 503;

        return response()->json([
            'success' => $health['status'] === 'ok',
            'data' => $health,
        ], $code);
    }

    public function observability(): JsonResponse
    {
        return $this->success(
            $this->observabilityService->buildOperationalSnapshot(),
            'Snapshot monitoring operasional platform berhasil dimuat.'
        );
    }
}
