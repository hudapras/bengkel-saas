<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingSlot extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'slot_date',
        'slot_time',
        'capacity',
        'booked_count',
        'is_blocked',
    ];

    protected function casts(): array
    {
        return [
            'slot_date' => 'date',
            'capacity' => 'integer',
            'booked_count' => 'integer',
            'is_blocked' => 'boolean',
        ];
    }

    public function availableCount(): int
    {
        if ($this->is_blocked) {
            return 0;
        }

        return max(0, $this->capacity - $this->booked_count);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
