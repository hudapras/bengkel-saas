<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use BelongsToTenant, HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'branch_code',
        'name',
        'phone',
        'whatsapp_number',
        'email',
        'address',
        'city',
        'province',
        'postal_code',
        'timezone',
        'is_default',
        'slot_capacity_per_hour',
        'operating_hours',
        'wo_prefix',
        'invoice_prefix',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'slot_capacity_per_hour' => 'integer',
            'operating_hours' => 'array',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_user')
            ->withPivot(['tenant_id', 'is_primary'])
            ->withTimestamps();
    }

    public function subscriptionItems(): HasMany
    {
        return $this->hasMany(SubscriptionBranchItem::class);
    }
}
