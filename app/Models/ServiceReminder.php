<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceReminder extends Model
{
    use BelongsToTenant, HasUuid;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_DUE = 'due';

    public const STATUS_SENT = 'sent';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_id',
        'customer_id',
        'vehicle_id',
        'source_work_order_id',
        'completed_work_order_id',
        'reminder_number',
        'idempotency_key',
        'scheduled_date',
        'base_odometer',
        'target_odometer',
        'interval_months_snapshot',
        'interval_km_snapshot',
        'status',
        'preferred_channel',
        'notification_id',
        'due_at',
        'sent_at',
        'completed_at',
        'cancelled_at',
        'cancel_reason',
        'failure_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'base_odometer' => 'integer',
            'target_odometer' => 'integer',
            'interval_months_snapshot' => 'integer',
            'interval_km_snapshot' => 'integer',
            'due_at' => 'datetime',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    public function sourceWorkOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'source_work_order_id')->withoutGlobalScopes();
    }

    public function completedWorkOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'completed_work_order_id')->withoutGlobalScopes();
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(WorkshopNotification::class, 'notification_id')->withoutGlobalScopes();
    }
}
