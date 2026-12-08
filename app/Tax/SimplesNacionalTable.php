<?php

namespace App\Tax;

/**
 * Tabelas do Simples Nacional para prestação de serviços (LC 123/2006, Anexos
 * III e V, redação da LC 155/2016 — vigentes desde 2018).
 *
 * Cada faixa: [limite RBT12 em centavos, alíquota nominal %, parcela a deduzir em centavos, repartição %].
 * Revise se houver alteração legal (inclusive pela transição da reforma tributária).
 */
final class SimplesNacionalTable
{
    public const LIMITS = [18_000_000, 36_000_000, 72_000_000, 180_000_000, 360_000_000, 480_000_000];

    /** Sublimite estadual/municipal: acima disso ISS é recolhido fora do DAS. */
    public const SUBLIMIT_CENTS = 360_000_000;

    public const ANNEX = [
        'III' => [
            [6.00, 0, ['IRPJ' => 4.00, 'CSLL' => 3.50, 'COFINS' => 12.82, 'PIS' => 2.78, 'CPP' => 43.40, 'ISS' => 33.50]],
            [11.20, 936_000, ['IRPJ' => 4.00, 'CSLL' => 3.50, 'COFINS' => 14.05, 'PIS' => 3.05, 'CPP' => 43.40, 'ISS' => 32.00]],
            [13.50, 1_764_000, ['IRPJ' => 4.00, 'CSLL' => 3.50, 'COFINS' => 13.64, 'PIS' => 2.96, 'CPP' => 43.40, 'ISS' => 32.50]],
            [16.00, 3_564_000, ['IRPJ' => 4.00, 'CSLL' => 3.50, 'COFINS' => 13.64, 'PIS' => 2.96, 'CPP' => 43.40, 'ISS' => 32.50]],
            [21.00, 12_564_000, ['IRPJ' => 4.00, 'CSLL' => 3.50, 'COFINS' => 12.82, 'PIS' => 2.78, 'CPP' => 43.40, 'ISS' => 33.50]],
            [33.00, 64_800_000, ['IRPJ' => 35.00, 'CSLL' => 15.00, 'COFINS' => 16.03, 'PIS' => 3.47, 'CPP' => 30.50, 'ISS' => 0.00]],
        ],
        'V' => [
            [15.50, 0, ['IRPJ' => 25.00, 'CSLL' => 15.00, 'COFINS' => 14.10, 'PIS' => 3.05, 'CPP' => 28.85, 'ISS' => 14.00]],
            [18.00, 450_000, ['IRPJ' => 23.00, 'CSLL' => 15.00, 'COFINS' => 14.10, 'PIS' => 3.05, 'CPP' => 27.85, 'ISS' => 17.00]],
            [19.50, 990_000, ['IRPJ' => 24.00, 'CSLL' => 15.00, 'COFINS' => 14.92, 'PIS' => 3.23, 'CPP' => 23.85, 'ISS' => 19.00]],
            [20.50, 1_710_000, ['IRPJ' => 21.00, 'CSLL' => 15.00, 'COFINS' => 15.74, 'PIS' => 3.41, 'CPP' => 23.85, 'ISS' => 21.00]],
            [23.00, 6_210_000, ['IRPJ' => 23.00, 'CSLL' => 12.50, 'COFINS' => 14.10, 'PIS' => 3.05, 'CPP' => 23.85, 'ISS' => 23.50]],
            [30.50, 54_000_000, ['IRPJ' => 35.00, 'CSLL' => 15.50, 'COFINS' => 16.44, 'PIS' => 3.56, 'CPP' => 29.50, 'ISS' => 0.00]],
        ],
    ];

    /** Faixa (1..6) para a receita bruta dos últimos 12 meses. */
    public static function bracket(int $rbt12Cents): int
    {
        foreach (self::LIMITS as $i => $limit) {
            if ($rbt12Cents <= $limit) {
                return $i + 1;
            }
        }

        return 6;
    }
}
