<?php

namespace Tests\Unit\Fiscal;

use App\Models\Company;
use App\Tax\TaxCalculator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class TaxCalculatorTest extends TestCase
{
    private function company(array $attrs): Company
    {
        return new Company(array_merge(['tax_regime' => 'simples_nacional', 'simples_annex' => 'III', 'use_fator_r' => true], $attrs));
    }

    public function test_simples_annex_iii_second_bracket(): void
    {
        // RBT12 R$ 300.000 -> faixa 2: (300000*11,2% - 9360)/300000 = 8,08%
        $calc = (new TaxCalculator)->calculate($this->company([]), CarbonImmutable::parse('2026-11-01'), 3_000_000, rbt12Cents: 30_000_000);

        $this->assertSame(2, $calc->bracket);
        $this->assertEqualsWithDelta(8.08, $calc->effectiveRate, 0.0001);
        $this->assertSame(242_400, $calc->totalCents);
        $this->assertSame('2026-12-20', $calc->dueDate);
    }

    public function test_fator_r_moves_to_annex_v(): void
    {
        $calc = (new TaxCalculator)->calculate($this->company([]), CarbonImmutable::parse('2026-11-01'), 1_000_000, rbt12Cents: 12_000_000, payroll12Cents: 1_000_000);

        $this->assertSame('V', $calc->annex);
        $this->assertSame(15.5, $calc->effectiveRate);
    }

    public function test_lucro_presumido(): void
    {
        $calc = (new TaxCalculator)->calculate($this->company(['tax_regime' => 'lucro_presumido']), CarbonImmutable::parse('2026-11-01'), 1_000_000, issCents: 20_000);
        $byTax = collect($calc->breakdown)->pluck('cents', 'tax');

        $this->assertSame(6_500, $byTax['PIS']);
        $this->assertSame(30_000, $byTax['COFINS']);
        $this->assertSame(48_000, $byTax['IRPJ']);
        $this->assertSame(28_800, $byTax['CSLL']);
        $this->assertSame(20_000, $byTax['ISS']);
    }
}
