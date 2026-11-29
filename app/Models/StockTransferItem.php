<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'stock_transfer_id',
        'sparepart_id',
        'qty_requested',
        'qty_dispatched',
        'qty_received',
        'unit_cost_snapshot',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_requested' => 'decimal:2',
            'qty_dispatched' => 'decimal:2',
            'qty_received' => 'decimal:2',
            'unit_cost_snapshot' => 'decimal:2',
        ];
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withoutGlobalScopes();
    }
}
