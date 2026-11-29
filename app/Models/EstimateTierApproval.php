<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EstimateTierApproval extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'fleet_company_id',
        'estimate_id',
        'estimate_version_id',
        'fleet_approval_tier_id',
        'tier_level',
        'tier_name_snapshot',
        'approved_by_user_id',
        'approver_name',
        'decision',
        'amount_snapshot',
        'notes',
        'ip_address',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'tier_level' => 'integer',
            'amount_snapshot' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Catatan persetujuan bertingkat (tier approval) bersifat permanen dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Catatan persetujuan bertingkat (tier approval) tidak dapat dihapus.');
        });
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class)->withoutGlobalScopes();
    }

    public function estimateVersion(): BelongsTo
    {
        return $this->belongsTo(EstimateVersion::class)->withoutGlobalScopes();
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(FleetApprovalTier::class, 'fleet_approval_tier_id')->withoutGlobalScopes();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
