<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentWebhookLog extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'provider',
        'webhook_event_id',
        'provider_transaction_id',
        'booking_payment_id',
        'invoice_id',
        'payment_id',
        'signature_valid',
        'processing_status',
        'headers_snapshot',
        'payload',
        'notes',
        'received_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'headers_snapshot' => 'array',
            'payload' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function bookingPayment(): BelongsTo
    {
        return $this->belongsTo(BookingPayment::class)->withoutGlobalScopes();
    }
}
