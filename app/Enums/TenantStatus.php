<?php

namespace App\Enums;

enum TenantStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Aktivasi',
            self::Active => 'Aktif',
            self::Suspended => 'Ditangguhkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            self::Active => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            self::Suspended => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            self::Expired => 'bg-slate-100 text-slate-700 ring-slate-600/20',
        };
    }
}
