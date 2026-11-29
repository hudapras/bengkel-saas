<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('purchasing.view');
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return (int) $purchaseOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('purchasing.view')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('purchasing.create');
    }

    public function receive(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return (int) $purchaseOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('purchasing.receive')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }
}
