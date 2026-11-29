<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case CreditApproved = 'credit_approved';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Issued => 'Terbit (Belum Lunas)',
            self::PartiallyPaid => 'Dibayar Sebagian',
            self::Paid => 'Lunas',
            self::CreditApproved => 'Tempo Disetujui Manager',
            self::Voided => 'Dibatalkan (Void)',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Issued, self::PartiallyPaid => 'warning',
            self::Paid => 'active',
            self::CreditApproved => 'info',
            self::Voided => 'danger',
        };
    }
}
