<?php

namespace App\Models;

use App\Enums\WorkOrderStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class WorkOrder extends Model
{
    use BelongsToBranch, BelongsToTenant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'wo_number',
        'booking_id',
        'vehicle_checkin_id',
        'customer_id',
        'fleet_company_id',
        'vehicle_id',
        'created_by',
        'service_advisor_id',
        'odometer',
        'odometer_out',
        'complaint',
        'advisor_notes',
        'status',
        'entered_at',
        'target_completion_at',
        'completed_at',
        'handover_at',
        'handed_over_by',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'has_approved_estimate',
        'qc_passed',
        'invoice_settled_or_credit_approved',
        'is_warranty_rework',
        'origin_work_order_id',
        'warranty_claim_id',
        'internal_rework_cost',
    ];

    protected function casts(): array
    {
        return [
            'odometer' => 'integer',
            'odometer_out' => 'integer',
            'entered_at' => 'datetime',
            'target_completion_at' => 'datetime',
            'completed_at' => 'datetime',
            'handover_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'has_approved_estimate' => 'boolean',
            'qc_passed' => 'boolean',
            'invoice_settled_or_credit_approved' => 'boolean',
            'is_warranty_rework' => 'boolean',
            'internal_rework_cost' => 'decimal:2',
        ];
    }

    public function statusEnum(): WorkOrderStatus
    {
        return WorkOrderStatus::tryFrom($this->status) ?? WorkOrderStatus::CheckedIn;
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withoutGlobalScopes();
    }

    public function checkin(): BelongsTo
    {
        return $this->belongsTo(VehicleCheckin::class, 'vehicle_checkin_id')->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function fleetCompany(): BelongsTo
    {
        return $this->belongsTo(FleetCompany::class)->withoutGlobalScopes();
    }

    public function handoverOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_by');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function serviceAdvisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'service_advisor_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class)->withoutGlobalScopes()->orderBy('id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(WorkOrderStatusHistory::class)->withoutGlobalScopes()->latest('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(WorkOrderAttachment::class)->withoutGlobalScopes()->latest('id');
    }

    public function estimate(): HasOne
    {
        return $this->hasOne(Estimate::class)->withoutGlobalScopes();
    }

    public function estimateApprovals(): HasMany
    {
        return $this->hasMany(EstimateApproval::class)->withoutGlobalScopes()->latest('id');
    }

    public function mechanicAssignments(): HasMany
    {
        return $this->hasMany(MechanicAssignment::class)->withoutGlobalScopes()->orderBy('id');
    }

    public function mechanicWorkLogs(): HasMany
    {
        return $this->hasMany(MechanicWorkLog::class)->withoutGlobalScopes()->latest('id');
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class)->withoutGlobalScopes()->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->withoutGlobalScopes()->latest('id');
    }

    public function activeInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->withoutGlobalScopes()->where('status', '!=', 'voided')->latestOfMany('id');
    }

    public function qualityControls(): HasMany
    {
        return $this->hasMany(QualityControl::class)->withoutGlobalScopes()->latest('id');
    }

    public function latestQualityControl(): HasOne
    {
        return $this->hasOne(QualityControl::class)->withoutGlobalScopes()->latestOfMany('id');
    }

    public function serviceWarranty(): HasOne
    {
        return $this->hasOne(ServiceWarranty::class)->withoutGlobalScopes();
    }

    public function originWorkOrder(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origin_work_order_id')->withoutGlobalScopes();
    }

    public function warrantyClaim(): BelongsTo
    {
        return $this->belongsTo(WarrantyClaim::class, 'warranty_claim_id')->withoutGlobalScopes();
    }
}
