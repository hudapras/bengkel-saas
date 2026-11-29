<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'branch_inventory_id',
        'sparepart_id',
        'work_order_id',
        'work_order_item_id',
        'estimate_version_id',
        'qty_requested',
        'qty_reserved',
        'qty_consumed',
        'qty_returned',
        'qty_released',
        'status',
        'reserved_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_requested' => 'decimal:2',
            'qty_reserved' => 'decimal:2',
            'qty_consumed' => 'decimal:2',
            'qty_returned' => 'decimal:2',
            'qty_released' => 'decimal:2',
        ];
    }

    /**
     * Sisa kuantitas yang saat ini masih menahan kunci pada branch_inventories.qty_reserved.
     */
    public function activeLockedQty(): float
    {
        return max(0, round((float) $this->qty_reserved - (float) $this->qty_consumed - (float) $this->qty_released, 2));
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withoutGlobalScopes();
    }

    public function branchInventory(): BelongsTo
    {
        return $this->belongsTo(BranchInventory::class)->withoutGlobalScopes();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class)->withoutGlobalScopes();
    }
}
