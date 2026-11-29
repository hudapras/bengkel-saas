<?php

namespace App\Services\Platform;

use App\Models\TenantFeatureFlag;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

class FeatureFlagService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function isEnabled(string $flagKey, ?int $tenantId = null): bool
    {
        $normalizedKey = strtolower(trim($flagKey));
        $cacheKey = 'bms:ff:'.($tenantId ?? 'global').':'.$normalizedKey;

        return (bool) Cache::remember($cacheKey, now()->addMinutes(5), function () use ($normalizedKey, $tenantId): bool {
            if ($tenantId !== null) {
                $tenantFlag = TenantFeatureFlag::query()
                    ->where('tenant_id', $tenantId)
                    ->where('flag_key', $normalizedKey)
                    ->first();

                if ($tenantFlag !== null) {
                    return (bool) $tenantFlag->is_enabled;
                }
            }

            $globalFlag = TenantFeatureFlag::query()
                ->whereNull('tenant_id')
                ->where('flag_key', $normalizedKey)
                ->first();

            return (bool) ($globalFlag?->is_enabled ?? false);
        });
    }

    public function setFlag(
        User $actor,
        string $flagKey,
        bool $isEnabled,
        ?int $tenantId = null,
        ?string $notes = null,
    ): TenantFeatureFlag {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Hanya Super Admin Platform yang dapat mengelola feature flag.');
        }

        $normalizedKey = strtolower(trim($flagKey));
        $flag = TenantFeatureFlag::query()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'flag_key' => $normalizedKey,
            ],
            [
                'is_enabled' => $isEnabled,
                'rollout_notes' => $notes,
                'updated_by' => $actor->id,
            ]
        );

        // Invalidasi cache terisolasi untuk kunci global maupun tenant terkait
        Cache::forget('bms:ff:'.($tenantId ?? 'global').':'.$normalizedKey);
        Cache::forget('bms:ff:global:'.$normalizedKey);

        $this->auditLogger->log(
            action: 'platform.feature_flag_updated',
            module: 'platform',
            entity: $flag,
            newValues: [
                'tenant_id' => $tenantId,
                'flag_key' => $normalizedKey,
                'is_enabled' => $isEnabled,
                'rollout_notes' => $notes,
            ],
            tenantId: $tenantId,
            actor: $actor,
        );

        return $flag->fresh();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listFlags(?int $tenantId = null): array
    {
        $query = TenantFeatureFlag::query()->orderBy('flag_key')->orderBy('tenant_id');
        if ($tenantId !== null) {
            $query->where(function ($q) use ($tenantId): void {
                $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
            });
        }

        return $query->get()->map(fn (TenantFeatureFlag $f) => [
            'id' => $f->id,
            'tenant_id' => $f->tenant_id,
            'flag_key' => $f->flag_key,
            'is_enabled' => (bool) $f->is_enabled,
            'rollout_notes' => $f->rollout_notes,
            'updated_at' => $f->updated_at?->toIso8601String(),
        ])->all();
    }
}
