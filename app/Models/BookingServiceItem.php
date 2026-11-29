<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingServiceItem extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $table = 'booking_services';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'booking_id',
        'vehicle_service_id',
        'service_code_snapshot',
        'service_name',
        'estimated_duration_minutes',
        'unit_price_snapshot',
        'qty',
        'subtotal_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'estimated_duration_minutes' => 'integer',
            'unit_price_snapshot' => 'decimal:2',
            'qty' => 'decimal:2',
            'subtotal_snapshot' => 'decimal:2',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
