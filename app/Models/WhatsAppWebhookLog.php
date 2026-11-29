<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class WhatsAppWebhookLog extends Model
{
    use HasUuid;

    protected $table = 'whatsapp_webhook_logs';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'provider',
        'webhook_event_id',
        'provider_message_id',
        'signature_valid',
        'processing_status',
        'headers_snapshot',
        'payload',
        'notes',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'headers_snapshot' => 'array',
            'payload' => 'array',
            'received_at' => 'datetime',
        ];
    }
}
