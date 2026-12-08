<?php

namespace App\Tax;

use App\Enums\TaxRegime;
use App\Models\Company;
use Carbon\CarbonImmutable;

/**
 * Estima os tributos de uma competência a partir da BASE (receita de serviço
 * da plataforma = soma das NFS-e autorizadas). É uma apuração de apoio: o
 * documento de arrecadação oficial (DAS via PGDAS-D, DARF via Sicalc, guia de
 * ISS do município) continua sendo gerado nos sistemas oficiais.
 */
class TaxCalculator
{
    private const LABELS = [
        'IRPJ' => 'IRPJ', 'CSLL' => 'CSLL', 'COFINS' => 'COFINS', 'PIS' => 'PIS/Pasep',
        'CPP' => 'Contribuição Previdenciária Patronal', 'ISS' => 'ISS', 'IRPJ_ADD' => 'Adicional de IRPJ',
        'DAS_MEI' => 'DAS-MEI',
    ];

    /**
     * @param  int  $baseCents  receita tributável da competência
     * @param  int  $issCents  ISS destacado nas notas (regimes fora do Simples)
     * @param  int|null  $rbt12Cents  receita bruta dos 12 meses anteriores
     * @param  int|null  $payroll12Cents  folha dos 12 meses anteriores (Fator R)
     */
    public function calculate(Company $company, CarbonImmutable $competence, int $baseCents, int $issCents = 0, ?int $rbt12Cents = null, ?int $payroll12Cents = null): TaxCalculation
    {
        return match ($company->tax_regime) {
            TaxRegime::SimplesNacional => $this->simples($company, $competence, $baseCents, (int) $rbt12Cents, $payroll12Cents),
            TaxRegime::Mei => $this->mei($company, $competence),
            TaxRegime::LucroPresumido => $this->presumido($competence, $baseCents, $issCents),
            TaxRegime::LucroReal => $this->real($competence, $baseCents, $issCents),
        };
    }

    private function simples(Company $company, CarbonImmutable $competence, int $base, int $rbt12, ?int $payroll12): TaxCalculation
    {
        $notes = [];

        // Início de atividade: sem histórico, RBT12 proporcional (receita do mês x 12).
        if ($rbt12 <= 0) {
            $rbt12 = $base * 12;
            $notes[] = 'Sem histórico de 12 meses: RBT12 estimada como receita do mês × 12 (regra de início de atividade). Informe a RBT12 real se a empresa já faturava antes do sistema.';
        }

        $annex = $company->simples_annex ?: 'III';
        if ($company->use_fator_r && $payroll12 !== null && $rbt12 > 0) {
            $fatorR = $payroll12 / $rbt12;
            $annex = $fatorR >= 0.28 ? 'III' : 'V';
            $notes[] = sprintf('Fator R = %.2f%% → Anexo %s.', $fatorR * 100, $annex);
        }

        $bracket = SimplesNacionalTable::bracket($rbt12);
        [$nominal, $deduction, $split] = SimplesNacionalTable::ANNEX[$annex][$bracket - 1];

        $effective = $rbt12 > 0 ? max(0, (($rbt12 * $nominal / 100) - $deduction) / $rbt12 * 100) : $nominal;
        $total = (int) round($base * $effective / 100);

        // ISS no Simples é limitado a 5% efetivos; o excesso vai para os tributos federais.
        $shares = $split;
        $issEffective = $effective * $shares['ISS'] / 100;
        if ($issEffective > 5) {
            $excess = $shares['ISS'] - (5 / $effective * 100);
            $shares['ISS'] -= $excess;
            $federal = array_diff_key($shares, ['ISS' => 0]);
            $federalSum = array_sum($federal);
            foreach ($federal as $tax => $pct) {
                $shares[$tax] += $excess * $pct / $federalSum;
            }
            $notes[] = 'Parcela de ISS limitada a 5% (excedente redistribuído aos tributos federais).';
        }

        if ($rbt12 > SimplesNacionalTable::SUBLIMIT_CENTS) {
            $notes[] = 'RBT12 acima do sublimite de R$ 3,6 milhões: o ISS deve ser recolhido fora do DAS, por guia municipal.';
        }

        $breakdown = $this->split($total, $shares, $effective);
        $notes[] = 'Gere o DAS oficial no PGDAS-D informando a receita de serviços da competência.';

        return new TaxCalculation(
            totalCents: $total,
            breakdown: array_values($breakdown),
            notes: $notes,
            annex: $annex,
            bracket: $bracket,
            nominalRate: $nominal,
            effectiveRate: round($effective, 4),
            rbt12Cents: $rbt12,
            dueDate: $competence->addMonthNoOverflow()->day(20)->toDateString(),
        );
    }

    private function mei(Company $company, CarbonImmutable $competence): TaxCalculation
    {
        $value = (int) ($company->mei_monthly_das_cents ?? 0);

        return new TaxCalculation(
            totalCents: $value,
            breakdown: [['tax' => 'DAS_MEI', 'label' => self::LABELS['DAS_MEI'], 'rate' => null, 'cents' => $value]],
            notes: [
                'MEI recolhe valor fixo mensal, independente do faturamento. Configure o valor do DAS-MEI na empresa.',
                'Atenção ao limite anual de faturamento do MEI.',
            ],
            dueDate: $competence->addMonthNoOverflow()->day(20)->toDateString(),
        );
    }

    private function presumido(CarbonImmutable $competence, int $base, int $iss): TaxCalculation
    {
        $presumed = (int) round($base * 0.32); // presunção de 32% para serviços
        $irpjAdd = max(0, (int) round(($presumed - 2_000_000) * 0.10)); // adicional 10% acima de R$ 20 mil/mês

        $items = [
            ['tax' => 'PIS', 'rate' => 0.65, 'cents' => (int) round($base * 0.0065)],
            ['tax' => 'COFINS', 'rate' => 3.00, 'cents' => (int) round($base * 0.03)],
            ['tax' => 'IRPJ', 'rate' => 4.80, 'cents' => (int) round($presumed * 0.15)],
            ['tax' => 'IRPJ_ADD', 'rate' => null, 'cents' => $irpjAdd],
            ['tax' => 'CSLL', 'rate' => 2.88, 'cents' => (int) round($presumed * 0.09)],
            ['tax' => 'ISS', 'rate' => $base > 0 ? round($iss / $base * 100, 2) : null, 'cents' => $iss],
        ];

        return $this->generic($items, $competence, [
            'IRPJ e CSLL são apurados trimestralmente; os valores mensais são uma provisão.',
            'O adicional de IRPJ considera R$ 20 mil/mês de lucro presumido (R$ 60 mil/trimestre).',
            'Emita os DARFs no Sicalc (PIS 8109, COFINS 2172, IRPJ 2089, CSLL 2372) e a guia de ISS no município.',
        ]);
    }

    private function real(CarbonImmutable $competence, int $base, int $iss): TaxCalculation
    {
        $items = [
            ['tax' => 'PIS', 'rate' => 1.65, 'cents' => (int) round($base * 0.0165)],
            ['tax' => 'COFINS', 'rate' => 7.60, 'cents' => (int) round($base * 0.076)],
            ['tax' => 'ISS', 'rate' => $base > 0 ? round($iss / $base * 100, 2) : null, 'cents' => $iss],
        ];

        return $this->generic($items, $competence, [
            'PIS/COFINS não cumulativos sem créditos: descontar os créditos apurados pela contabilidade.',
            'IRPJ e CSLL no Lucro Real dependem do lucro contábil e não são estimados aqui.',
        ]);
    }

    private function generic(array $items, CarbonImmutable $competence, array $notes): TaxCalculation
    {
        $breakdown = array_map(fn ($i) => $i + ['label' => self::LABELS[$i['tax']]], $items);

        return new TaxCalculation(
            totalCents: array_sum(array_column($items, 'cents')),
            breakdown: array_values(array_filter($breakdown, fn ($i) => $i['cents'] > 0 || $i['tax'] !== 'IRPJ_ADD')),
            notes: array_values($notes),
            dueDate: $competence->addMonthNoOverflow()->day(25)->toDateString(),
        );
    }

    /** Reparte o total entre os tributos; o arredondamento residual fica no maior. */
    private function split(int $total, array $shares, float $effective): array
    {
        $rows = [];
        foreach ($shares as $tax => $pct) {
            $rows[] = [
                'tax' => $tax,
                'label' => self::LABELS[$tax],
                'rate' => round($effective * $pct / 100, 4),
                'cents' => (int) floor($total * $pct / 100),
            ];
        }

        $diff = $total - array_sum(array_column($rows, 'cents'));
        if ($diff !== 0 && $rows) {
            $maxIndex = array_keys(array_column($rows, 'cents'), max(array_column($rows, 'cents')))[0];
            $rows[$maxIndex]['cents'] += $diff;
        }

        return array_values(array_filter($rows, fn ($r) => $r['cents'] > 0));
    }
}
