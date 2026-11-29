<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EstimateVersion extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'estimate_id',
        'work_order_id',
        'previous_version_id',
        'version_number',
        'version_code',
        'status',
        'subtotal_services',
        'subtotal_parts',
        'additional_fees',
        'discount_amount',
        'tax_rate',
        'tax_amount',
        'grand_total',
        'previous_approved_total',
        'requires_new_approval',
        'revision_reason',
        'customer_notes',
        'internal_notes',
        'valid_until',
        'sent_at',
        'sent_by',
        'decided_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'subtotal_services' => 'decimal:2',
            'subtotal_parts' => 'decimal:2',
            'additional_fees' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'previous_approved_total' => 'decimal:2',
            'requires_new_approval' => 'boolean',
            'valid_until' => 'datetime',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class)->withoutGlobalScopes();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function previousVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_version_id')->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->withoutGlobalScopes()->orderBy('sort_order')->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(EstimateApproval::class)->withoutGlobalScopes()->latest('id');
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(EstimateApprovalToken::class)->withoutGlobalScopes()->latest('id');
    }

    public function tierApprovals(): HasMany
    {
        return $this->hasMany(EstimateTierApproval::class)->withoutGlobalScopes()->orderBy('tier_level');
    }
}
