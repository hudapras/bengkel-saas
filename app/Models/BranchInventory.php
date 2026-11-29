<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BranchInventory extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'sparepart_id',
        'qty_on_hand',
        'qty_reserved',
        'min_stock',
        'average_cost',
        'rack_location',
    ];

    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'decimal:2',
            'qty_reserved' => 'decimal:2',
            'min_stock' => 'decimal:2',
            'average_cost' => 'decimal:2',
        ];
    }

    public function availableQty(): float
    {
        return max(0, round((float) $this->qty_on_hand - (float) $this->qty_reserved, 2));
    }

    public function isLowStock(): bool
    {
        return $this->availableQty() <= (float) $this->min_stock;
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withoutGlobalScopes();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->withoutGlobalScopes()->latest('id');
    }
}
