<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'invoice_id',
        'work_order_id',
        'payment_number',
        'payment_method',
        'gateway_provider',
        'provider_transaction_id',
        'payment_reference',
        'idempotency_key',
        'amount',
        'applied_amount',
        'overpayment_amount',
        'refunded_amount',
        'status',
        'proof_tenant_file_id',
        'received_by',
        'verified_by',
        'paid_at',
        'expires_at',
        'notes',
        'gateway_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'applied_amount' => 'decimal:2',
            'overpayment_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'gateway_payload' => 'array',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScopes();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function proofFile(): BelongsTo
    {
        return $this->belongsTo(TenantFile::class, 'proof_tenant_file_id')->withoutGlobalScopes();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->withoutGlobalScopes()->latest('id');
    }
}
