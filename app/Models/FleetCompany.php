<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FleetCompany extends Model
{
    use BelongsToTenant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'code',
        'name',
        'npwp',
        'email',
        'phone',
        'pic_name',
        'address',
        'approval_limit_amount',
        'credit_limit',
        'payment_term_days',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'approval_limit_amount' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'payment_term_days' => 'integer',
        ];
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function fleetUsers(): HasMany
    {
        return $this->hasMany(FleetUser::class)->withoutGlobalScopes();
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class)->withoutGlobalScopes();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->withoutGlobalScopes();
    }

    public function divisions(): HasMany
    {
        return $this->hasMany(FleetDivision::class)->withoutGlobalScopes()->orderBy('name');
    }

    public function approvalTiers(): HasMany
    {
        return $this->hasMany(FleetApprovalTier::class)->withoutGlobalScopes()->orderBy('tier_level');
    }

    public function placementHistories(): HasMany
    {
        return $this->hasMany(FleetVehiclePlacementHistory::class)->withoutGlobalScopes()->latest('id');
    }
}
