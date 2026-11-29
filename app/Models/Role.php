<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'slug',
        'name',
        'scope',
        'is_system',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'role_user')
            ->withPivot('tenant_id')
            ->withTimestamps();
    }

    public function scopeForCurrentTenant(Builder $query): Builder
    {
        $tenantId = app(TenantContext::class)->tenantId();

        if ($tenantId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('roles.tenant_id', $tenantId)->where('roles.scope', 'tenant');
    }
}
