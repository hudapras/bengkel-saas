<?php

namespace App\Enums;

enum BookingStatus: string
{
    case WaitingDp = 'waiting_dp';
    case WaitingConfirmation = 'waiting_confirmation';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::WaitingDp => 'Menunggu DP',
            self::WaitingConfirmation => 'Menunggu Konfirmasi',
            self::Confirmed => 'Terkonfirmasi',
            self::CheckedIn => 'Check-in',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::WaitingDp => 'warning',
            self::WaitingConfirmation => 'pending',
            self::Confirmed => 'info',
            self::CheckedIn => 'trial',
            self::Completed => 'active',
            self::Cancelled => 'danger',
            self::Expired => 'inactive',
        };
    }

    public function occupiesSlot(): bool
    {
        return in_array($this, [
            self::WaitingDp,
            self::WaitingConfirmation,
            self::Confirmed,
            self::CheckedIn,
            self::Completed,
        ], true);
    }
}
