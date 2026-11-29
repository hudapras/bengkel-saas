<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EstimateApproval extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'estimate_id',
        'estimate_version_id',
        'token_id',
        'decision',
        'channel',
        'confirmation_media',
        'approved_by_user_id',
        'recorded_by_user_id',
        'approver_name',
        'approver_role_label',
        'approver_contact',
        'total_amount_snapshot',
        'notes',
        'ip_address',
        'user_agent',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'total_amount_snapshot' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Riwayat persetujuan estimasi bersifat permanen (immutable) dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Riwayat persetujuan estimasi tidak dapat dihapus.');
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

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
