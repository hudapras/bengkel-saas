<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    private const MASKED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'token_hash',
        'client_secret',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        string $action,
        string $module,
        Model|string|null $entity = null,
        string|int|null $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $tenantId = null,
        ?int $branchId = null,
        ?User $actor = null,
        ?string $purpose = null,
    ): AuditLog {
        $context = app(TenantContext::class);
        $resolvedActor = $actor ?? $context->user() ?? auth()->user();

        $resolvedEntityType = null;
        $resolvedEntityId = $entityId !== null ? (string) $entityId : null;

        if ($entity instanceof Model) {
            $resolvedEntityType = $entity->getMorphClass();
            $resolvedEntityId = (string) $entity->getKey();
            if ($tenantId === null && isset($entity->tenant_id)) {
                $tenantId = (int) $entity->tenant_id;
            }
        } elseif (is_string($entity)) {
            $resolvedEntityType = $entity;
        }

        $resolvedTenantId = $tenantId ?? $context->tenantId() ?? $resolvedActor?->tenant_id;
        $resolvedBranchId = $branchId ?? $context->branchId();
        $resolvedPurpose = $purpose ?? $context->platformAccessPurpose();

        $request = app()->bound('request') ? request() : null;

        return AuditLog::query()->create([
            'tenant_id' => $resolvedTenantId,
            'branch_id' => $resolvedBranchId,
            'user_id' => $resolvedActor?->id,
            'action' => $action,
            'module' => $module,
            'entity_type' => $resolvedEntityType,
            'entity_id' => $resolvedEntityId,
            'purpose' => $resolvedPurpose,
            'old_values' => $this->sanitize($oldValues),
            'new_values' => $this->sanitize($newValues),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 1000) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $cleaned = [];
        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::MASKED_KEYS, true)) {
                $cleaned[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $cleaned[$key] = $this->sanitize($value);
            } else {
                $cleaned[$key] = $value;
            }
        }

        return $cleaned;
    }
}
