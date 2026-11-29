<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'code',
        'name',
        'contact_person',
        'phone',
        'email',
        'npwp',
        'address',
        'payment_term_days',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'payment_term_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->withoutGlobalScopes()->latest('id');
    }
}
