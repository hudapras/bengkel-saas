<?php

namespace App\Models;

use App\Models\Concerns\HasRolesAndPermissions;
use App\Models\Concerns\HasUuid;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRolesAndPermissions, HasUuid, Notifiable, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'default_branch_id',
        'customer_id',
        'fleet_company_id',
        'name',
        'email',
        'phone',
        'password',
        'avatar',
        'status',
        'pdp_consent_at',
        'email_verified_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'pdp_consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function defaultBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'default_branch_id')->withoutGlobalScopes();
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user')
            ->withoutGlobalScopes()
            ->withPivot(['tenant_id', 'is_primary'])
            ->withTimestamps();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function scopeForCurrentTenant(Builder $query): Builder
    {
        $tenantId = app(TenantContext::class)->tenantId();

        if ($tenantId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('users.tenant_id', $tenantId);
    }

    public function canAccessBranch(Branch|int $branch): bool
    {
        if ($this->isSuperAdmin()) {
            return false;
        }

        $branchId = $branch instanceof Branch ? $branch->id : $branch;
        $branchModel = $branch instanceof Branch
            ? $branch
            : Branch::withoutTenantScope()->find($branchId);

        if (! $branchModel || (int) $branchModel->tenant_id !== (int) $this->tenant_id) {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }

        return $this->branches()->where('branches.id', $branchId)->exists();
    }

    public function isPureMechanic(): bool
    {
        return $this->hasRole('mechanic')
            && ! $this->isOwner()
            && ! $this->hasPermissionTo('work_orders.create')
            && ! $this->hasPermissionTo('mechanics.assign');
    }
}
