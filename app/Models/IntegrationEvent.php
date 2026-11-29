<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationEvent extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'event_uuid',
        'tenant_id',
        'user_id',
        'provider',
        'direction',
        'event_type',
        'entity_type',
        'entity_id',
        'external_id',
        'request_payload',
        'response_payload',
        'status',
        'attempts',
        'max_attempts',
        'error_message',
        'next_retry_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
