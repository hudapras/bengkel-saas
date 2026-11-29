<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'goods_receipt_id',
        'purchase_order_item_id',
        'sparepart_id',
        'qty_received',
        'qty_damaged',
        'qty_short',
        'qty_returned_to_supplier',
        'unit_cost',
        'stock_movement_id',
        'notes',
        'condition_notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_received' => 'decimal:2',
            'qty_damaged' => 'decimal:2',
            'qty_short' => 'decimal:2',
            'qty_returned_to_supplier' => 'decimal:2',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class)->withoutGlobalScopes();
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withoutGlobalScopes();
    }
}
