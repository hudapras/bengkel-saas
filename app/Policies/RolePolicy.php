<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\TenantFile;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('roles.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('roles.manage');
    }

    public function update(User $user, Role $role): bool
    {
        if ($role->tenant_id === null || (int) $role->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return $user->hasPermissionTo('roles.manage');
    }
}
