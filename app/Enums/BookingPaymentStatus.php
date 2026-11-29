<?php

namespace App\Enums;

enum BookingPaymentStatus: string
{
    case Pending = 'pending';
    case WaitingVerification = 'waiting_verification';
    case Success = 'success';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::WaitingVerification => 'Menunggu Verifikasi',
            self::Success => 'Berhasil (Sah)',
            self::Failed => 'Gagal / Ditolak',
            self::Expired => 'Kedaluwarsa',
            self::Refunded => 'Dikembalikan Penuh',
            self::PartiallyRefunded => 'Dikembalikan Sebagian',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pending => 'pending',
            self::WaitingVerification => 'warning',
            self::Success => 'active',
            self::Failed => 'danger',
            self::Expired => 'inactive',
            self::Refunded, self::PartiallyRefunded => 'info',
        };
    }
}
