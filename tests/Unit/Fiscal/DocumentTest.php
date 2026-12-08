<?php

namespace Tests\Unit\Fiscal;

use App\Nfse\Support\Document;
use App\Nfse\Support\Money;
use PHPUnit\Framework\TestCase;

class DocumentTest extends TestCase
{
    public function test_validates_cpf_and_cnpj(): void
    {
        $this->assertTrue(Document::isCpf('529.982.247-25'));
        $this->assertFalse(Document::isCpf('111.111.111-11'));
        $this->assertFalse(Document::isCpf('529.982.247-24'));
        $this->assertTrue(Document::isCnpj('11.222.333/0001-81'));
        $this->assertFalse(Document::isCnpj('11.222.333/0001-80'));
        $this->assertSame('52998224725', Document::normalize('529.982.247-25'));
        $this->assertNull(Document::normalize('123'));
        $this->assertSame('11.222.333/0001-81', Document::format('11222333000181'));
    }

    public function test_money_helpers(): void
    {
        $this->assertSame('5.00', Money::toDecimal(500));
        $this->assertSame('1234.05', Money::toDecimal(123405));
        $this->assertSame(10, Money::percent(500, '2.00'));
    }
}
