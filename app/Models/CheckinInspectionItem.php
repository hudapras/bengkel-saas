<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckinInspectionItem extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'checkin_inspection_id',
        'item_name',
        'result_status',
        'notes',
        'photo_tenant_file_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(TenantFile::class, 'photo_tenant_file_id')->withoutGlobalScopes();
    }
}
