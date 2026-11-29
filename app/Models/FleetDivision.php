<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FleetDivision extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'fleet_company_id',
        'code',
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'fleet_division_id')->withoutGlobalScopes();
    }

    public function fleetUsers(): HasMany
    {
        return $this->hasMany(FleetUser::class, 'fleet_division_id')->withoutGlobalScopes();
    }
}
