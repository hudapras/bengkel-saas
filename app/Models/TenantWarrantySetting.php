<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantWarrantySetting extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'is_enabled',
        'default_duration_days',
        'default_km_limit',
        'coverage_terms',
        'exclusions_notes',
        'auto_issue_on_wo_complete',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'default_duration_days' => 'integer',
            'default_km_limit' => 'integer',
            'auto_issue_on_wo_complete' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
