<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CheckinInspection extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'vehicle_checkin_id',
        'vehicle_type_id',
        'checklist_template_snapshot',
        'inspector_id',
        'inspected_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'checklist_template_snapshot' => 'array',
            'inspected_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CheckinInspectionItem::class)->withoutGlobalScopes()->orderBy('sort_order');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }
}
