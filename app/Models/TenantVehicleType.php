<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantVehicleType extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'vehicle_type_id',
        'is_enabled',
        'custom_label',
        'checklist_config',
        'qc_required',
        'qc_checklist_config',
        'service_interval_km',
        'service_interval_months',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'checklist_config' => 'array',
            'qc_required' => 'boolean',
            'qc_checklist_config' => 'array',
            'service_interval_km' => 'integer',
            'service_interval_months' => 'integer',
            'settings' => 'array',
        ];
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }
}
