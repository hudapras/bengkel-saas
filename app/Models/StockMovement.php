<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockMovement extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'branch_inventory_id',
        'sparepart_id',
        'movement_number',
        'movement_type',
        'qty_change',
        'reserved_change',
        'qty_before',
        'qty_after',
        'reserved_before',
        'reserved_after',
        'unit_cost',
        'reference_type',
        'reference_id',
        'performed_by',
        'notes',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'qty_change' => 'decimal:2',
            'reserved_change' => 'decimal:2',
            'qty_before' => 'decimal:2',
            'qty_after' => 'decimal:2',
            'reserved_before' => 'decimal:2',
            'reserved_after' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Buku besar mutasi stok (stock_movements) bersifat immutable dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Buku besar mutasi stok (stock_movements) bersifat immutable dan tidak dapat dihapus.');
        });
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withoutGlobalScopes();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
