<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Invoice extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'replaces_invoice_id',
        'customer_id',
        'fleet_company_id',
        'vehicle_id',
        'invoice_number',
        'status',
        'payment_term_type',
        'due_date',
        'subtotal_services',
        'subtotal_parts',
        'additional_fees',
        'discount_amount',
        'tax_rate',
        'tax_amount',
        'grand_total',
        'dp_allocated_amount',
        'paid_amount',
        'overpayment_amount',
        'balance_due',
        'credit_approved_by',
        'credit_approved_at',
        'credit_approval_notes',
        'issued_by',
        'issued_at',
        'voided_by',
        'voided_at',
        'void_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'subtotal_services' => 'decimal:2',
            'subtotal_parts' => 'decimal:2',
            'additional_fees' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'dp_allocated_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'overpayment_amount' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'credit_approved_at' => 'datetime',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // ATURAN WAJIB #7: Invoice dilarang dihapus permanen setelah diterbitkan!
        static::deleting(function (): void {
            throw new LogicException('Invoice tidak boleh dihapus permanen; gunakan prosedur Pembatalan & Penerbitan Ulang (Void & Reissue).');
        });
    }

    public function statusEnum(): InvoiceStatus
    {
        return InvoiceStatus::tryFrom($this->status) ?? InvoiceStatus::Issued;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withoutGlobalScopes();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function replacesInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_invoice_id')->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function creditApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credit_approved_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->withoutGlobalScopes()->orderBy('id');
    }

    public function dpAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->withoutGlobalScopes()->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->withoutGlobalScopes()->latest('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->withoutGlobalScopes()->latest('id');
    }
}
