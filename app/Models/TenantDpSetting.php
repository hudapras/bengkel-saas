<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class TenantDpSetting extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'dp_mode',
        'sandbox_gateway_enabled',
        'calculation_type',
        'fixed_amount',
        'percentage_value',
        'payment_deadline_minutes',
        'refundable_before_hours',
        'refund_policy_notes',
        'bank_accounts',
        'webhook_secret',
        'checkin_photo_categories',
        'updated_by',
    ];

    protected $hidden = [
        'webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'sandbox_gateway_enabled' => 'boolean',
            'fixed_amount' => 'decimal:2',
            'percentage_value' => 'decimal:2',
            'payment_deadline_minutes' => 'integer',
            'refundable_before_hours' => 'integer',
            'bank_accounts' => 'array',
            'checkin_photo_categories' => 'array',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultPhotoCategories(): array
    {
        return [
            'front' => 'Tampak Depan',
            'rear' => 'Tampak Belakang',
            'right' => 'Sisi Kanan',
            'left' => 'Sisi Kiri',
            'interior' => 'Interior',
            'dashboard' => 'Dashboard & Odometer',
            'special_condition' => 'Kondisi Khusus / Kerusakan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function resolvedPhotoCategories(): array
    {
        if (is_array($this->checkin_photo_categories) && $this->checkin_photo_categories !== []) {
            return $this->checkin_photo_categories;
        }

        return self::defaultPhotoCategories();
    }
}
