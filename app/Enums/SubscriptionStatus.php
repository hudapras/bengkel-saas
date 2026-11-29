<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Masa Trial',
            self::Active => 'Aktif',
            self::PastDue => 'Menunggak',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function allowsWriteOperations(): bool
    {
        return in_array($this, [self::Trial, self::Active], true);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Trial => 'bg-sky-50 text-sky-700 ring-sky-600/20',
            self::Active => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            self::PastDue => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            self::Expired => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            self::Cancelled => 'bg-slate-100 text-slate-700 ring-slate-600/20',
        };
    }
}
