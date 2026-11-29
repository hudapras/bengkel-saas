<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarrantyClaim extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'service_warranty_id',
        'origin_work_order_id',
        'rework_work_order_id',
        'vehicle_id',
        'customer_id',
        'claim_number',
        'submitted_by',
        'customer_complaint',
        'claimed_odometer',
        'inspection_notes',
        'inspected_by',
        'inspected_at',
        'status',
        'decided_by',
        'decided_at',
        'rejection_reason',
        'internal_rework_cost',
        'resolution_notes',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'claimed_odometer' => 'integer',
            'inspected_at' => 'datetime',
            'decided_at' => 'datetime',
            'internal_rework_cost' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(ServiceWarranty::class, 'service_warranty_id')->withoutGlobalScopes();
    }

    public function originWorkOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'origin_work_order_id')->withoutGlobalScopes();
    }

    public function reworkWorkOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'rework_work_order_id')->withoutGlobalScopes();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
