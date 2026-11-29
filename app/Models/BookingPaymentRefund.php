<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingPaymentRefund extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'booking_payment_id',
        'refund_number',
        'amount',
        'refund_method',
        'status',
        'provider_refund_id',
        'reason',
        'requested_by',
        'processed_by',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    public function bookingPayment(): BelongsTo
    {
        return $this->belongsTo(BookingPayment::class)->withoutGlobalScopes();
    }
}
