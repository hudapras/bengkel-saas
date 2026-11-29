<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class WhatsAppTemplate extends Model
{
    use BelongsToTenant, HasUuid;

    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'template_code',
        'event_type',
        'language_code',
        'body_template',
        'approval_status',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
