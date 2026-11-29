<?php

namespace App\Enums;

enum WorkOrderStatus: string
{
    case Booking = 'booking';
    case CheckedIn = 'checked_in';
    case WaitingApproval = 'waiting_approval';
    case InProgress = 'in_progress';
    case WaitingParts = 'waiting_parts';
    case Qc = 'qc';
    case ReadyForPickup = 'ready_for_pickup';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Booking => 'Booking',
            self::CheckedIn => 'Check-in',
            self::WaitingApproval => 'Menunggu Persetujuan',
            self::InProgress => 'Dikerjakan',
            self::WaitingParts => 'Menunggu Suku Cadang',
            self::Qc => 'QC',
            self::ReadyForPickup => 'Siap Diambil',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Booking => 'neutral',
            self::CheckedIn => 'trial',
            self::WaitingApproval => 'warning',
            self::InProgress => 'info',
            self::WaitingParts => 'pending',
            self::Qc => 'info',
            self::ReadyForPickup => 'active',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
