<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'stock_opname_id',
        'sparepart_id',
        'system_qty',
        'reserved_qty_snapshot',
        'physical_qty',
        'variance_qty',
        'unit_cost_snapshot',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'system_qty' => 'decimal:2',
            'reserved_qty_snapshot' => 'decimal:2',
            'physical_qty' => 'decimal:2',
            'variance_qty' => 'decimal:2',
            'unit_cost_snapshot' => 'decimal:2',
        ];
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withoutGlobalScopes();
    }

    public function stockOpname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id')->withoutGlobalScopes();
    }
}
