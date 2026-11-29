<?php

namespace App\Models;

use App\Enums\BookingPaymentStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingPayment extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'booking_id',
        'payment_number',
        'payment_method',
        'gateway_provider',
        'provider_transaction_id',
        'payment_reference',
        'idempotency_key',
        'amount',
        'allocated_amount',
        'overpayment_amount',
        'status',
        'bank_destination',
        'sender_bank_name',
        'sender_account_name',
        'proof_tenant_file_id',
        'submitted_by',
        'submitted_at',
        'verified_by',
        'verified_at',
        'verification_notes',
        'expires_at',
        'paid_at',
        'gateway_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'overpayment_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'gateway_payload' => 'array',
        ];
    }

    public function statusEnum(): BookingPaymentStatus
    {
        return BookingPaymentStatus::tryFrom($this->status) ?? BookingPaymentStatus::Pending;
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withoutGlobalScopes();
    }

    public function proofFile(): BelongsTo
    {
        return $this->belongsTo(TenantFile::class, 'proof_tenant_file_id')->withoutGlobalScopes();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(BookingPaymentRefund::class)->withoutGlobalScopes();
    }
}
