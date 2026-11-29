<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('branches.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        if ((int) $branch->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if (! $user->hasPermissionTo('branches.view')) {
            return false;
        }

        return $user->canAccessBranch($branch);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('branches.create');
    }

    public function update(User $user, Branch $branch): bool
    {
        return (int) $branch->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('branches.update')
            && $user->canAccessBranch($branch);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return (int) $branch->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('branches.delete')
            && ! $branch->is_default;
    }
}
