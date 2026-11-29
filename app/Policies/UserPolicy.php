<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        if ($target->tenant_id === null || (int) $target->tenant_id !== (int) $actor->tenant_id) {
            return false;
        }

        return $actor->id === $target->id || $actor->hasPermissionTo('users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermissionTo('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        if ($target->tenant_id === null || (int) $target->tenant_id !== (int) $actor->tenant_id) {
            return false;
        }

        // Non-Owner tidak boleh memodifikasi akun Owner
        if ($target->isOwner() && ! $actor->isOwner()) {
            return false;
        }

        return $actor->hasPermissionTo('users.update');
    }

    public function delete(User $actor, User $target): bool
    {
        if ($target->tenant_id === null || (int) $target->tenant_id !== (int) $actor->tenant_id) {
            return false;
        }

        if ($actor->id === $target->id || $target->isOwner()) {
            return false;
        }

        return $actor->hasPermissionTo('users.delete');
    }
}
