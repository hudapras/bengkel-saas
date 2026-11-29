<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToTenant, HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'fleet_company_id',
        'external_owner_id',
        'customer_code',
        'customer_type',
        'name',
        'phone',
        'email',
        'address',
        'city',
        'notes',
        'status',
        'pdp_consent_at',
        'communication_opt_in',
        'preferred_notification_channel',
        'communication_consent_recorded_at',
        'communication_opted_out_at',
    ];

    protected function casts(): array
    {
        return [
            'pdp_consent_at' => 'datetime',
            'communication_opt_in' => 'boolean',
            'communication_consent_recorded_at' => 'datetime',
            'communication_opted_out_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
