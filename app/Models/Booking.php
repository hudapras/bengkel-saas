<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'booking_number',
        'booking_source',
        'is_walk_in',
        'customer_id',
        'fleet_company_id',
        'vehicle_id',
        'booking_slot_id',
        'booking_date',
        'booking_time',
        'estimated_duration_minutes',
        'estimated_total',
        'complaint',
        'notes',
        'status',
        'dp_mode_snapshot',
        'dp_required_amount',
        'dp_paid_amount',
        'dp_status',
        'dp_hold_expires_at',
        'confirmed_at',
        'checked_in_at',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_walk_in' => 'boolean',
            'booking_date' => 'date',
            'estimated_duration_minutes' => 'integer',
            'estimated_total' => 'decimal:2',
            'dp_required_amount' => 'decimal:2',
            'dp_paid_amount' => 'decimal:2',
            'dp_hold_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function statusEnum(): BookingStatus
    {
        return BookingStatus::tryFrom($this->status) ?? BookingStatus::WaitingConfirmation;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(BookingSlot::class, 'booking_slot_id')->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function services(): HasMany
    {
        return $this->hasMany(BookingServiceItem::class, 'booking_id')->withoutGlobalScopes();
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class, 'booking_id')->withoutGlobalScopes()->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class, 'booking_id')->withoutGlobalScopes()->latest('id');
    }

    public function checkin(): HasOne
    {
        return $this->hasOne(VehicleCheckin::class, 'booking_id')->withoutGlobalScopes();
    }

    public function workOrder(): HasOne
    {
        return $this->hasOne(WorkOrder::class, 'booking_id')->withoutGlobalScopes();
    }
}
