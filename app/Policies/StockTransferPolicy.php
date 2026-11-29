<?php

namespace App\Policies;

use App\Models\StockTransfer;
use App\Models\User;

class StockTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('spareparts.view')
            || $user->hasPermissionTo('stock_transfers.create')
            || $user->hasPermissionTo('stock_transfers.receive');
    }

    public function view(User $user, StockTransfer $transfer): bool
    {
        if ((int) $transfer->tenant_id !== (int) $user->tenant_id || ! $this->viewAny($user)) {
            return false;
        }

        if ($user->isOwner()) {
            return true;
        }

        return $user->canAccessBranch($transfer->from_branch_id)
            || $user->canAccessBranch($transfer->to_branch_id);
    }

    public function dispatchFrom(User $user, int $fromBranchId): bool
    {
        return $user->hasPermissionTo('stock_transfers.create') && $user->canAccessBranch($fromBranchId);
    }

    public function receiveInto(User $user, StockTransfer $transfer): bool
    {
        return (int) $transfer->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('stock_transfers.receive')
            && $user->canAccessBranch($transfer->to_branch_id);
    }
}
