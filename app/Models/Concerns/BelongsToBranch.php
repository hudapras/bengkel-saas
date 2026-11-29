<?php

namespace App\Models\Concerns;

use App\Exceptions\TenantIsolationViolationException;
use App\Models\Branch;
use App\Models\Scopes\BranchScope;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToBranch
{
    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function ($model): void {
            $context = app(TenantContext::class);

            if ($context->isBypassing()) {
                return;
            }

            if (empty($model->branch_id) && $context->branchId() !== null) {
                $model->branch_id = $context->branchId();
            }

            if (! empty($model->branch_id) && $context->tenantId() !== null) {
                $branch = $context->withoutScope(
                    fn () => Branch::withoutTenantScope()
                        ->whereKey($model->branch_id)
                        ->where('tenant_id', $context->tenantId())
                        ->first()
                );

                if (! $branch) {
                    throw new TenantIsolationViolationException('Cabang tidak valid untuk tenant aktif.');
                }

                $user = $context->user();
                if ($user && ! $user->isOwner() && ! $user->isSuperAdmin() && ! $user->isCustomer() && ! $user->isFleetManager()) {
                    if (! in_array((int) $model->branch_id, $context->allowedBranchIds(), true)) {
                        throw new TenantIsolationViolationException('Anda tidak memiliki hak akses pada cabang tersebut.');
                    }
                }
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function scopeWithoutBranchScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(BranchScope::class);
    }
}
