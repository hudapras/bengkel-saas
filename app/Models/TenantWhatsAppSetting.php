<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantWhatsAppSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_whatsapp_settings';

    protected $fillable = [
        'tenant_id',
        'provider',
        'is_enabled',
        'is_production_approved',
        'sender_phone_number',
        'api_endpoint',
        'api_token',
        'webhook_secret',
        'default_max_attempts',
        'updated_by',
    ];

    /**
     * Kredensial rahasia WAJIB disembunyikan dari serialisasi JSON (tidak pernah dikirim ke Flutter/frontend!).
     */
    protected $hidden = [
        'api_token',
        'webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_production_approved' => 'boolean',
            'api_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'default_max_attempts' => 'integer',
        ];
    }
}
