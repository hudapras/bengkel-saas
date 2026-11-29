<?php

namespace App\Policies;

use App\Models\Sparepart;
use App\Models\User;

class SparepartPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('spareparts.view');
    }

    public function view(User $user, Sparepart $sparepart): bool
    {
        return (int) $sparepart->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('spareparts.view');
    }

    public function manage(User $user): bool
    {
        return $user->hasPermissionTo('spareparts.manage');
    }

    public function mutateInventory(User $user, int $branchId): bool
    {
        return $user->hasPermissionTo('inventory.manage') && $user->canAccessBranch($branchId);
    }
}
