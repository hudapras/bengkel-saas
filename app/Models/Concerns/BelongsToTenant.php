<?php

namespace App\Models\Concerns;

use App\Exceptions\TenantIsolationViolationException;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model): void {
            $context = app(TenantContext::class);

            if ($context->isBypassing()) {
                return;
            }

            $activeTenantId = $context->tenantId();

            if ($activeTenantId === null) {
                if (empty($model->tenant_id)) {
                    throw new TenantIsolationViolationException('Tidak dapat membuat data bisnis tanpa konteks tenant yang valid.');
                }

                return;
            }

            if (! empty($model->tenant_id) && (int) $model->tenant_id !== $activeTenantId) {
                throw new TenantIsolationViolationException('Manipulasi tenant_id terdeteksi dan diblokir oleh sistem.');
            }

            $model->tenant_id = $activeTenantId;
        });

        static::updating(function ($model): void {
            if ($model->isDirty('tenant_id') && $model->getOriginal('tenant_id') !== null) {
                throw new TenantIsolationViolationException('Perubahan kepemilikan tenant_id pada data yang sudah ada tidak diizinkan.');
            }

            $context = app(TenantContext::class);
            if (! $context->isBypassing() && $context->tenantId() !== null) {
                if ((int) $model->getOriginal('tenant_id') !== $context->tenantId()) {
                    throw new TenantIsolationViolationException();
                }
            }
        });

        static::deleting(function ($model): void {
            $context = app(TenantContext::class);
            if (! $context->isBypassing() && $context->tenantId() !== null) {
                if ((int) $model->getOriginal('tenant_id') !== $context->tenantId()) {
                    throw new TenantIsolationViolationException();
                }
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }
}
