<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;

class TenantContext
{
    private ?Tenant $tenant = null;

    private ?Branch $branch = null;

    private ?User $user = null;

    private bool $platformScope = false;

    private bool $bypassScope = false;

    private ?string $platformAccessPurpose = null;

    /** @var list<int>|null */
    private ?array $cachedAllowedBranchIds = null;

    public function setTenant(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->cachedAllowedBranchIds = null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function tenantId(): ?int
    {
        return $this->tenant?->id;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function setBranch(?Branch $branch): void
    {
        $this->branch = $branch;
    }

    public function branch(): ?Branch
    {
        return $this->branch;
    }

    public function branchId(): ?int
    {
        return $this->branch?->id;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;
        $this->cachedAllowedBranchIds = null;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function setPlatformScope(bool $platformScope, ?string $purpose = null): void
    {
        $this->platformScope = $platformScope;
        $this->platformAccessPurpose = $purpose;
    }

    public function isPlatformScope(): bool
    {
        return $this->platformScope;
    }

    public function platformAccessPurpose(): ?string
    {
        return $this->platformAccessPurpose;
    }

    public function isBypassing(): bool
    {
        return $this->bypassScope;
    }

    /**
     * Jalankan callback dengan menonaktifkan filter TenantScope secara terkendali
     * (khusus proses internal seeder, autentikasi awal, atau agregasi statistik platform).
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function withoutScope(callable $callback): mixed
    {
        $previous = $this->bypassScope;
        $this->bypassScope = true;

        try {
            return $callback();
        } finally {
            $this->bypassScope = $previous;
        }
    }

    /**
     * Jalankan callback dalam konteks tenant tertentu secara aman lalu pulihkan konteks semula.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function runForTenant(Tenant $tenant, callable $callback, ?Branch $branch = null): mixed
    {
        $prevTenant = $this->tenant;
        $prevBranch = $this->branch;
        $prevAllowed = $this->cachedAllowedBranchIds;

        $this->tenant = $tenant;
        $this->branch = $branch;
        $this->cachedAllowedBranchIds = null;

        try {
            return $callback();
        } finally {
            $this->tenant = $prevTenant;
            $this->branch = $prevBranch;
            $this->cachedAllowedBranchIds = $prevAllowed;
        }
    }

    /**
     * Daftar ID cabang yang diizinkan untuk diakses user saat ini dalam tenant aktif.
     *
     * @return list<int>
     */
    public function allowedBranchIds(): array
    {
        if ($this->cachedAllowedBranchIds !== null) {
            return $this->cachedAllowedBranchIds;
        }

        if (! $this->tenant) {
            return $this->cachedAllowedBranchIds = [];
        }

        if (! $this->user || $this->user->isOwner() || $this->user->isSuperAdmin()) {
            return $this->cachedAllowedBranchIds = $this->withoutScope(
                fn () => Branch::query()
                    ->where('tenant_id', $this->tenant->id)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            );
        }

        return $this->cachedAllowedBranchIds = $this->user->branches()
            ->where('branches.tenant_id', $this->tenant->id)
            ->pluck('branches.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->branch = null;
        $this->user = null;
        $this->platformScope = false;
        $this->bypassScope = false;
        $this->platformAccessPurpose = null;
        $this->cachedAllowedBranchIds = null;
    }
}
