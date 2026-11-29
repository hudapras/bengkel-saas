<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use BelongsToTenant, HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'customer_id',
        'fleet_company_id',
        'fleet_division_id',
        'external_vehicle_id',
        'vehicle_type_id',
        'plate_number',
        'vin',
        'brand',
        'model',
        'production_year',
        'color',
        'engine_number',
        'transmission',
        'fuel_type',
        'current_odometer',
        'previous_odometer',
        'odometer_needs_verification',
        'odometer_verification_note',
        'notes',
        'integration_status',
        'last_synced_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'production_year' => 'integer',
            'current_odometer' => 'integer',
            'previous_odometer' => 'integer',
            'odometer_needs_verification' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class);
    }

    public function fleetDivision(): BelongsTo
    {
        return $this->belongsTo(FleetDivision::class, 'fleet_division_id')->withoutGlobalScopes();
    }

    public function placementHistories(): HasMany
    {
        return $this->hasMany(FleetVehiclePlacementHistory::class)->withoutGlobalScopes()->latest('id');
    }

    public function ownershipHistories(): HasMany
    {
        return $this->hasMany(CustomerVehicleHistory::class)->latest('id');
    }

    public function serviceReminders(): HasMany
    {
        return $this->hasMany(ServiceReminder::class)->withoutGlobalScopes()->latest('id');
    }
}
