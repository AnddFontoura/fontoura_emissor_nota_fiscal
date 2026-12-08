<?php

namespace App\Nfse\Support;

final class Money
{
    /** Centavos -> "123.45" (formato decimal dos XMLs fiscais). */
    public static function toDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Percentual de um valor em centavos, arredondado half-up. */
    public static function percent(int $cents, float|string $rate): int
    {
        return (int) round($cents * (float) $rate / 100, 0, PHP_ROUND_HALF_UP);
    }
}
