<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityControlItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'quality_control_id',
        'item_name',
        'status',
        'notes',
        'photo_tenant_file_id',
    ];

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(TenantFile::class, 'photo_tenant_file_id')->withoutGlobalScopes();
    }

    public function qualityControl(): BelongsTo
    {
        return $this->belongsTo(QualityControl::class)->withoutGlobalScopes();
    }
}
