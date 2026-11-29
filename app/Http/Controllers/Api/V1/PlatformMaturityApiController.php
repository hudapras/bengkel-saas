<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Customer;
use App\Models\Vehicle;
use App\Services\Platform\FeatureFlagService;
use App\Services\Platform\PlatformUsageAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformMaturityApiController extends ApiController
{
    public function __construct(
        private readonly PlatformUsageAnalyticsService $usageService,
        private readonly FeatureFlagService $featureFlagService,
    ) {}

    public function usage(): JsonResponse
    {
        return $this->success(
            $this->usageService->buildPlatformUsageReport(),
            'Laporan penggunaan & kapasitas platform berhasil dimuat.'
        );
    }

    public function listFeatureFlags(Request $request): JsonResponse
    {
        $tenantId = $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null;

        return $this->success(
            $this->featureFlagService->listFlags($tenantId),
            'Daftar feature flag berhasil dimuat.'
        );
    }

    public function upsertFeatureFlag(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'flag_key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9._-]+$/i'],
            'is_enabled' => ['required', 'boolean'],
            'tenant_id' => ['nullable', 'integer'],
            'rollout_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $flag = $this->featureFlagService->setFlag(
            actor: $request->user(),
            flagKey: $validated['flag_key'],
            isEnabled: (bool) $validated['is_enabled'],
            tenantId: isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null,
            notes: $validated['rollout_notes'] ?? null,
        );

        return $this->success($flag, 'Feature flag berhasil diperbarui.');
    }

    /**
     * Tahap D — Pencarian cepat terpadu Pelanggan & Kendaraan (plat/VIN/telepon) dalam satu request ringan.
     */
    public function quickLookup(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('customers.view') || $user->hasPermissionTo('vehicles.view'), 403);

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->success([
                'query' => $q,
                'customers' => [],
                'vehicles' => [],
            ], 'Masukkan minimal 2 karakter untuk pencarian cepat.');
        }

        $customers = Customer::query()
            ->where(function ($cq) use ($q): void {
                $cq->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('customer_code', 'like', "%{$q}%");
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'uuid', 'customer_code', 'name', 'phone', 'customer_type']);

        $vehicles = Vehicle::query()
            ->with('customer:id,name,phone')
            ->where(function ($vq) use ($q): void {
                $vq->where('plate_number', 'like', "%{$q}%")
                    ->orWhere('vin', 'like', "%{$q}%")
                    ->orWhere('brand', 'like', "%{$q}%")
                    ->orWhere('model', 'like', "%{$q}%");
            })
            ->orderBy('plate_number')
            ->limit(10)
            ->get(['id', 'uuid', 'customer_id', 'plate_number', 'vin', 'brand', 'model', 'current_odometer']);

        return $this->success([
            'query' => $q,
            'customers' => $customers,
            'vehicles' => $vehicles,
        ], 'Hasil pencarian cepat berhasil dimuat.');
    }
}
