<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FleetApprovalTier extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'fleet_company_id',
        'tier_level',
        'tier_name',
        'min_amount',
        'max_amount',
        'required_fleet_role',
        'approver_user_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tier_level' => 'integer',
            'min_amount' => 'decimal:2',
            'max_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }
}
