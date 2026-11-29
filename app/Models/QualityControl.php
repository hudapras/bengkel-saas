<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QualityControl extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'qc_number',
        'attempt_number',
        'inspector_id',
        'result',
        'road_test_done',
        'odometer_out',
        'notes',
        'checklist_template_snapshot',
        'photo_tenant_file_id',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'road_test_done' => 'boolean',
            'odometer_out' => 'integer',
            'checklist_template_snapshot' => 'array',
            'inspected_at' => 'datetime',
        ];
    }

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(TenantFile::class, 'photo_tenant_file_id')->withoutGlobalScopes();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QualityControlItem::class)->withoutGlobalScopes()->orderBy('id');
    }
}
