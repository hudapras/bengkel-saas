<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'subscription_plan_id',
        'status',
        'max_branches_snapshot',
        'price_snapshot',
        'trial_ends_at',
        'starts_at',
        'ends_at',
        'grace_ends_at',
        'activated_by',
        'activated_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'max_branches_snapshot' => 'integer',
            'price_snapshot' => 'decimal:2',
            'trial_ends_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function statusEnum(): SubscriptionStatus
    {
        return SubscriptionStatus::tryFrom($this->status) ?? SubscriptionStatus::Expired;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function branchItems(): HasMany
    {
        return $this->hasMany(SubscriptionBranchItem::class)->withoutGlobalScopes();
    }
}
