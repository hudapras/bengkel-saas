<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppOutboundMessage extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $table = 'whatsapp_outbound_messages';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'customer_id',
        'notification_id',
        'event_type',
        'template_code',
        'recipient_phone',
        'idempotency_key',
        'provider',
        'provider_message_id',
        'payload_snapshot',
        'status',
        'attempts',
        'max_attempts',
        'last_error',
        'queued_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_snapshot' => 'array',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(WorkshopNotification::class, 'notification_id')->withoutGlobalScopes();
    }
}
