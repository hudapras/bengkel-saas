<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

class TenantRule
{
    /**
     * Validasi exists yang terikat ketat ke tenant_id aktif (mencegah Cross-Tenant ID Probing).
     */
    public static function exists(string $table, string $column = 'id', ?int $tenantId = null): Exists
    {
        $resolvedTenantId = $tenantId ?? app(TenantContext::class)->tenantId();

        return Rule::exists($table, $column)->where(function ($query) use ($resolvedTenantId): void {
            if ($resolvedTenantId === null) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->where('tenant_id', $resolvedTenantId);
        });
    }

    /**
     * Validasi unique yang terikat ke tenant_id aktif.
     */
    public static function unique(string $table, string $column = 'NULL', ?int $tenantId = null): Unique
    {
        $resolvedTenantId = $tenantId ?? app(TenantContext::class)->tenantId();

        return Rule::unique($table, $column)->where(function ($query) use ($resolvedTenantId): void {
            if ($resolvedTenantId !== null) {
                $query->where('tenant_id', $resolvedTenantId);
            }
        });
    }
}
