<?php

namespace App\Enums;

enum TaxRegime: string
{
    case SimplesNacional = 'simples_nacional';
    case Mei = 'mei';
    case LucroPresumido = 'lucro_presumido';
    case LucroReal = 'lucro_real';

    public function label(): string
    {
        return match ($this) {
            self::SimplesNacional => 'Simples Nacional',
            self::Mei => 'MEI',
            self::LucroPresumido => 'Lucro Presumido',
            self::LucroReal => 'Lucro Real',
        };
    }

    /** opSimpNac da DPS: 1 = não optante, 2 = MEI, 3 = ME/EPP optante do Simples. */
    public function simplesOption(): int
    {
        return match ($this) {
            self::Mei => 2,
            self::SimplesNacional => 3,
            default => 1,
        };
    }
}
