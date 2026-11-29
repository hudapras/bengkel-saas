<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sparepart extends Model
{
    use BelongsToTenant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'category_id',
        'sku',
        'barcode',
        'name',
        'brand',
        'unit',
        'cost_price',
        'selling_price',
        'default_min_stock',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'default_min_stock' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(SparepartCategory::class, 'category_id');
    }

    public function branchInventories(): HasMany
    {
        return $this->hasMany(BranchInventory::class)->withoutGlobalScopes();
    }
}
