<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'code',
        'name',
        'slug',
        'business_name',
        'owner_name',
        'npwp',
        'email',
        'phone',
        'whatsapp_number',
        'address',
        'logo',
        'currency',
        'tax_percentage',
        'timezone',
        'status',
        'trial_started_at',
        'trial_ends_at',
        'vehicle_integration_enabled',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'tax_percentage' => 'decimal:2',
            'trial_started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'vehicle_integration_enabled' => 'boolean',
            'settings' => 'array',
        ];
    }

    public function statusEnum(): TenantStatus
    {
        return TenantStatus::tryFrom($this->status) ?? TenantStatus::Pending;
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class)->withoutGlobalScopes();
    }

    public function defaultBranch(): HasOne
    {
        return $this->hasOne(Branch::class)->withoutGlobalScopes()->where('is_default', true);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)->withoutGlobalScopes()->latest('id');
    }

    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->withoutGlobalScopes()->latestOfMany();
    }

    public function tenantVehicleTypes(): HasMany
    {
        return $this->hasMany(TenantVehicleType::class)->withoutGlobalScopes();
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class)->withoutGlobalScopes();
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class)->withoutGlobalScopes();
    }

    /**
     * Apakah tenant diizinkan melakukan mutasi/pembuatan transaksi baru.
     */
    public function allowsWriteOperations(): bool
    {
        if ($this->status !== TenantStatus::Active->value) {
            return false;
        }

        $sub = $this->currentSubscription;
        if (! $sub) {
            return false;
        }

        $subStatus = SubscriptionStatus::tryFrom($sub->status);
        if (! $subStatus || ! $subStatus->allowsWriteOperations()) {
            return false;
        }

        if ($sub->ends_at && $sub->ends_at->isPast()) {
            return false;
        }

        if ($subStatus === SubscriptionStatus::Trial && $sub->trial_ends_at && $sub->trial_ends_at->isPast()) {
            return false;
        }

        return true;
    }
}
