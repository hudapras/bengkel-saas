<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MechanicWorkLog extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'mechanic_assignment_id',
        'work_order_item_id',
        'mechanic_id',
        'client_draft_uuid',
        'log_type',
        'logged_at',
        'duration_minutes',
        'notes',
        'checklist_payload',
        'requested_items_payload',
        'photo_tenant_file_id',
        'followup_status',
        'reviewed_by',
        'reviewed_at',
        'converted_estimate_version_id',
    ];

    protected function casts(): array
    {
        return [
            'logged_at' => 'datetime',
            'duration_minutes' => 'integer',
            'checklist_payload' => 'array',
            'requested_items_payload' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(MechanicAssignment::class, 'mechanic_assignment_id')->withoutGlobalScopes();
    }

    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class)->withoutGlobalScopes();
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(TenantFile::class, 'photo_tenant_file_id')->withoutGlobalScopes();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function convertedEstimateVersion(): BelongsTo
    {
        return $this->belongsTo(EstimateVersion::class, 'converted_estimate_version_id')->withoutGlobalScopes();
    }
}
