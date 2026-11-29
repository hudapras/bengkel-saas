<?php

namespace App\Policies;

use App\Models\StockOpname;
use App\Models\User;

class StockOpnamePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('spareparts.view') || $user->hasPermissionTo('stock_opnames.create');
    }

    public function view(User $user, StockOpname $opname): bool
    {
        return (int) $opname->tenant_id === (int) $user->tenant_id
            && $user->canAccessBranch($opname->branch_id)
            && $this->viewAny($user);
    }

    public function create(User $user, int $branchId): bool
    {
        return $user->hasPermissionTo('stock_opnames.create') && $user->canAccessBranch($branchId);
    }

    public function approve(User $user, StockOpname $opname): bool
    {
        return (int) $opname->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('stock_opnames.approve')
            && $user->canAccessBranch($opname->branch_id);
    }
}
