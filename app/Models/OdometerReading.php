<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OdometerReading extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'vehicle_id',
        'vehicle_checkin_id',
        'odometer_value',
        'previous_value',
        'unit',
        'source',
        'recorded_at',
        'recorded_by',
        'verification_status',
        'notes',
        'sync_status',
        'integration_event_id',
    ];

    protected function casts(): array
    {
        return [
            'odometer_value' => 'integer',
            'previous_value' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
