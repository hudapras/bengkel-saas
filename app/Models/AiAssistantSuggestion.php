<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAssistantSuggestion extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'vehicle_id',
        'requested_by',
        'provider',
        'is_advisory_only',
        'sanitized_context_snapshot',
        'complaint_summary',
        'service_history_summary',
        'initial_inspection_suggestions',
        'data_sources_used',
        'incomplete_history_warning',
        'feedback_status',
        'feedback_by',
        'feedback_notes',
        'feedback_at',
    ];

    protected function casts(): array
    {
        return [
            'is_advisory_only' => 'boolean',
            'sanitized_context_snapshot' => 'array',
            'initial_inspection_suggestions' => 'array',
            'data_sources_used' => 'array',
            'incomplete_history_warning' => 'boolean',
            'feedback_at' => 'datetime',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }
}
