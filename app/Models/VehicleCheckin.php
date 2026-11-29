<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VehicleCheckin extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'checkin_number',
        'booking_id',
        'customer_id',
        'vehicle_id',
        'checked_in_by',
        'checked_in_at',
        'odometer_value',
        'odometer_unit',
        'fuel_level',
        'customer_complaint',
        'vehicle_condition',
        'advisor_notes',
    ];

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'odometer_value' => 'integer',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function inspection(): HasOne
    {
        return $this->hasOne(CheckinInspection::class)->withoutGlobalScopes();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CheckinPhoto::class)->withoutGlobalScopes();
    }

    public function odometerReading(): HasOne
    {
        return $this->hasOne(OdometerReading::class)->withoutGlobalScopes();
    }

    public function workOrder(): HasOne
    {
        return $this->hasOne(WorkOrder::class)->withoutGlobalScopes();
    }
}
