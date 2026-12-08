<?php

namespace App\Enums;

enum InvoiceGrouping: string
{
    case PerTransaction = 'per_transaction';
    case MonthlyPerPayer = 'monthly_per_payer';

    public function label(): string
    {
        return match ($this) {
            self::PerTransaction => 'Uma nota por transação',
            self::MonthlyPerPayer => 'Uma nota por pagador por mês',
        };
    }
}
