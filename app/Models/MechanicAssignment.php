<?php

namespace App\Models;

use App\Enums\MechanicAssignmentStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MechanicAssignment extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'work_order_item_id',
        'mechanic_id',
        'assigned_by',
        'assignment_role',
        'status',
        'estimated_minutes',
        'actual_minutes',
        'rework_count',
        'started_at',
        'paused_at',
        'completed_at',
        'notes',
        'rework_notes',
        'last_rework_qc_id',
    ];

    protected function casts(): array
    {
        return [
            'estimated_minutes' => 'integer',
            'actual_minutes' => 'integer',
            'rework_count' => 'integer',
            'started_at' => 'datetime',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function statusEnum(): MechanicAssignmentStatus
    {
        return MechanicAssignmentStatus::tryFrom($this->status) ?? MechanicAssignmentStatus::Assigned;
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class)->withoutGlobalScopes();
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function workLogs(): HasMany
    {
        return $this->hasMany(MechanicWorkLog::class)->withoutGlobalScopes()->latest('id');
    }
}
