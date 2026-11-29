<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FleetVehiclePlacementHistory extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'fleet_company_id',
        'vehicle_id',
        'from_division_id',
        'to_division_id',
        'changed_by',
        'notes',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Riwayat penempatan divisi kendaraan armada bersifat permanen (immutable) dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Riwayat penempatan divisi kendaraan armada tidak dapat dihapus.');
        });
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    public function fromDivision(): BelongsTo
    {
        return $this->belongsTo(FleetDivision::class, 'from_division_id')->withoutGlobalScopes();
    }

    public function toDivision(): BelongsTo
    {
        return $this->belongsTo(FleetDivision::class, 'to_division_id')->withoutGlobalScopes();
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
