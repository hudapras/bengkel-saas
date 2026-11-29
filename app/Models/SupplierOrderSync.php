<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierOrderSync extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'purchase_order_id',
        'supplier_id',
        'provider',
        'idempotency_key',
        'external_order_id',
        'sync_status',
        'local_po_status_snapshot',
        'supplier_status',
        'reconciliation_status',
        'attempts',
        'max_attempts',
        'request_payload',
        'response_payload',
        'last_error',
        'synced_at',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'synced_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withoutGlobalScopes();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withoutGlobalScopes();
    }
}
