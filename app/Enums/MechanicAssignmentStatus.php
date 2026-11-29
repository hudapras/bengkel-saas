<?php

namespace App\Enums;

enum MechanicAssignmentStatus: string
{
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Ditugaskan',
            self::InProgress => 'Sedang Dikerjakan',
            self::Paused => 'Dijeda',
            self::Completed => 'Selesai Dikerjakan',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Assigned => 'info',
            self::InProgress => 'active',
            self::Paused => 'warning',
            self::Completed => 'active',
            self::Cancelled => 'danger',
        };
    }
}
