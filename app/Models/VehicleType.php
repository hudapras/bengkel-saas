<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleType extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid',
        'code',
        'name',
        'description',
        'default_checklist_config',
        'default_service_interval_km',
        'default_service_interval_months',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'default_checklist_config' => 'array',
            'default_service_interval_km' => 'integer',
            'default_service_interval_months' => 'integer',
            'is_system' => 'boolean',
        ];
    }

    public function tenantConfigs(): HasMany
    {
        return $this->hasMany(TenantVehicleType::class);
    }
}
