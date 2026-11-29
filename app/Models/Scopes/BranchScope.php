<?php

namespace App\Models\Scopes;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassing()) {
            return;
        }

        $user = $context->user();
        if (! $user) {
            return;
        }

        // Owner dapat melihat seluruh cabang dalam tenant-nya;
        // Pelanggan & Fleet Manager dibatasi oleh kepemilikan customer_id / fleet_company_id di Policy/Query
        // sehingga tetap dapat memantau kendaraannya yang diservis di cabang mana pun dalam tenant yang sama.
        if ($user->isOwner() || $user->isSuperAdmin() || $user->isCustomer() || $user->isFleetManager()) {
            return;
        }

        $allowedBranchIds = $context->allowedBranchIds();
        if ($allowedBranchIds === []) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->whereIn($model->qualifyColumn('branch_id'), $allowedBranchIds);
    }
}
