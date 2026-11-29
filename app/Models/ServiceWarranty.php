<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceWarranty extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'work_order_id',
        'vehicle_id',
        'customer_id',
        'fleet_company_id',
        'warranty_number',
        'start_date',
        'end_date',
        'start_odometer',
        'max_odometer',
        'covered_items_snapshot',
        'terms_notes',
        'exclusions_notes',
        'status',
        'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'start_odometer' => 'integer',
            'max_odometer' => 'integer',
            'covered_items_snapshot' => 'array',
        ];
    }

    public function isCurrentlyActive(?int $odometer = null): bool
    {
        if (in_array($this->status, ['voided', 'expired'], true)) {
            return false;
        }

        if ($this->end_date && Carbon::today()->gt(Carbon::parse($this->end_date)->startOfDay())) {
            return false;
        }

        if ($this->max_odometer !== null && $odometer !== null && $odometer > (int) $this->max_odometer) {
            return false;
        }

        return true;
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withoutGlobalScopes();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class)->withoutGlobalScopes()->latest('id');
    }
}
