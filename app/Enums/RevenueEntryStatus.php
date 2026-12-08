<?php

namespace App\Enums;

enum RevenueEntryStatus: string
{
    case Pending = 'pending';     // pronta para virar nota
    case Invoiced = 'invoiced';   // vinculada a uma nota
    case Skipped = 'skipped';     // ignorada (sem documento, valor <= 0...)
    case Refunded = 'refunded';   // estornada na origem

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Invoiced => 'Faturada',
            self::Skipped => 'Ignorada',
            self::Refunded => 'Estornada',
        };
    }
}
