<?php

namespace App\Models;

use App\Enums\EstimateStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Estimate extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'customer_id',
        'fleet_company_id',
        'vehicle_id',
        'estimate_number',
        'current_version_number',
        'current_version_id',
        'approved_version_id',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'current_version_number' => 'integer',
        ];
    }

    public function statusEnum(): EstimateStatus
    {
        return EstimateStatus::tryFrom($this->status) ?? EstimateStatus::Draft;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withoutGlobalScopes();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(EstimateVersion::class, 'current_version_id')->withoutGlobalScopes();
    }

    public function approvedVersion(): BelongsTo
    {
        return $this->belongsTo(EstimateVersion::class, 'approved_version_id')->withoutGlobalScopes();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(EstimateVersion::class)->withoutGlobalScopes()->orderByDesc('version_number');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(EstimateApproval::class)->withoutGlobalScopes()->latest('id');
    }

    public function approvalTokens(): HasMany
    {
        return $this->hasMany(EstimateApprovalToken::class)->withoutGlobalScopes()->latest('id');
    }
}
