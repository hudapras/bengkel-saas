<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FleetUser extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'fleet_company_id',
        'fleet_division_id',
        'user_id',
        'fleet_role',
        'can_approve_estimate',
        'approval_limit',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'can_approve_estimate' => 'boolean',
            'approval_limit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(FleetDivision::class, 'fleet_division_id')->withoutGlobalScopes();
    }
}
