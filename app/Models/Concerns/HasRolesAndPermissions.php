<?php

namespace App\Models\Concerns;

use App\Enums\RoleSlug;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

trait HasRolesAndPermissions
{
    /** @var array<string, bool>|null */
    private ?array $memoizedPermissionMap = null;

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')
            ->withPivot('tenant_id')
            ->withTimestamps();
    }

    public function flushPermissionCache(): void
    {
        $this->memoizedPermissionMap = null;
        $this->unsetRelation('roles');
    }

    public function hasRole(string|RoleSlug $role): bool
    {
        $slug = $role instanceof RoleSlug ? $role->value : $role;

        return $this->roles->contains(fn (Role $r) => $r->slug === $slug);
    }

    /**
     * @param  list<string|RoleSlug>  $roles
     */
    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    public function primaryRole(): ?Role
    {
        return $this->roles->first();
    }

    public function isSuperAdmin(): bool
    {
        return $this->tenant_id === null && $this->hasRole(RoleSlug::SuperAdmin);
    }

    public function isOwner(): bool
    {
        return $this->tenant_id !== null && $this->hasRole(RoleSlug::Owner);
    }

    public function isCustomer(): bool
    {
        return $this->tenant_id !== null && $this->hasRole(RoleSlug::Customer);
    }

    public function isFleetManager(): bool
    {
        return $this->tenant_id !== null && $this->hasRole(RoleSlug::FleetManager);
    }

    public function hasPermissionTo(string $permissionSlug): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        $map = $this->permissionMap();

        return $map[$permissionSlug] ?? false;
    }

    /**
     * @return array<string, bool>
     */
    public function permissionMap(): array
    {
        if ($this->memoizedPermissionMap !== null) {
            return $this->memoizedPermissionMap;
        }

        $this->loadMissing('roles.permissions');

        $map = [];

        if ($this->isSuperAdmin()) {
            // Super Admin memegang seluruh permission cakupan platform secara penuh,
            // tetapi tidak mencampuri cakupan operasional tenant secara langsung.
            $platformSlugs = Permission::query()
                ->where('scope', 'platform')
                ->pluck('slug')
                ->all();

            foreach ($platformSlugs as $slug) {
                $map[$slug] = true;
            }
        }

        if ($this->isOwner()) {
            // Owner Bengkel memiliki akses penuh dalam cakupan tenant miliknya.
            $tenantSlugs = Permission::query()
                ->where('scope', 'tenant')
                ->pluck('slug')
                ->all();

            foreach ($tenantSlugs as $slug) {
                $map[$slug] = true;
            }
        }

        foreach ($this->roles as $role) {
            if ($this->tenant_id !== null && $role->tenant_id !== null && (int) $role->tenant_id !== (int) $this->tenant_id) {
                continue;
            }

            foreach ($role->permissions as $permission) {
                $map[$permission->slug] = true;
            }
        }

        return $this->memoizedPermissionMap = $map;
    }
}
