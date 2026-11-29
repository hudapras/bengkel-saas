<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Models\Permission;
use App\Models\Role;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RolePermissionService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRole(array $data): Role
    {
        return DB::transaction(function () use ($data): Role {
            $tenant = $this->tenantContext->tenant();
            $slug = Str::slug($data['slug'] ?? $data['name'], '_');

            if ($slug === RoleSlug::SuperAdmin->value) {
                throw ValidationException::withMessages([
                    'name' => ['Nama role tersebut dicadangkan untuk platform.'],
                ]);
            }

            if (Role::query()->where('tenant_id', $tenant->id)->where('slug', $slug)->exists()) {
                throw ValidationException::withMessages([
                    'name' => ['Role dengan kode tersebut sudah tersedia pada bengkel Anda.'],
                ]);
            }

            $role = Role::query()->create([
                'tenant_id' => $tenant->id,
                'slug' => $slug,
                'name' => $data['name'],
                'scope' => 'tenant',
                'is_system' => false,
                'description' => $data['description'] ?? null,
            ]);

            $permissionIds = $this->resolveValidTenantPermissionIds($data['permissions'] ?? []);
            $role->permissions()->sync($permissionIds);

            $this->auditLogger->log(
                action: 'role.created',
                module: 'roles',
                entity: $role,
                newValues: [
                    'name' => $role->name,
                    'slug' => $role->slug,
                    'permissions' => $role->permissions()->pluck('slug')->all(),
                ],
            );

            return $role->load('permissions');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRole(Role $role, array $data): Role
    {
        return DB::transaction(function () use ($role, $data): Role {
            if ($role->slug === RoleSlug::Owner->value) {
                throw ValidationException::withMessages([
                    'permissions' => ['Hak akses Owner Bengkel bersifat penuh dan tidak dapat dikurangi demi keamanan kepemilikan.'],
                ]);
            }

            $oldPermissions = $role->permissions()->pluck('slug')->all();

            $role->update([
                'name' => $data['name'] ?? $role->name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $role->description,
            ]);

            if (array_key_exists('permissions', $data)) {
                $permissionIds = $this->resolveValidTenantPermissionIds($data['permissions'] ?? []);
                $role->permissions()->sync($permissionIds);
            }

            $newPermissions = $role->permissions()->pluck('slug')->all();

            $this->auditLogger->log(
                action: 'role.permissions_updated',
                module: 'roles',
                entity: $role,
                oldValues: ['permissions' => $oldPermissions],
                newValues: ['permissions' => $newPermissions],
            );

            return $role->load('permissions');
        });
    }

    /**
     * Pastikan tenant HANYA dapat menyematkan permission bercakupan 'tenant' (bukan 'platform').
     *
     * @param  array<int, int|string>  $permissionsInput
     * @return list<int>
     */
    private function resolveValidTenantPermissionIds(array $permissionsInput): array
    {
        if ($permissionsInput === []) {
            return [];
        }

        $ids = array_filter($permissionsInput, fn ($v) => is_numeric($v));
        $slugs = array_filter($permissionsInput, fn ($v) => ! is_numeric($v));

        return Permission::query()
            ->where('scope', 'tenant')
            ->where(function ($q) use ($ids, $slugs): void {
                if ($ids !== []) {
                    $q->orWhereIn('id', array_map('intval', $ids));
                }
                if ($slugs !== []) {
                    $q->orWhereIn('slug', array_map('strval', $slugs));
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
