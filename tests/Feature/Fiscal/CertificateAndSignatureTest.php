<?php

namespace Tests\Feature\Fiscal;

use App\Enums\InvoiceStatus;
use App\Models\Certificate;
use App\Models\Invoice;
use App\Nfse\Certificates\CertificateException;
use App\Nfse\Certificates\CertificateReader;
use App\Nfse\Xml\DpsBuilder;
use App\Nfse\Xml\XmlSigner;
use App\Services\CertificateService;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FiscalFixtures;
use Tests\TestCase;

class CertificateAndSignatureTest extends TestCase
{
    use FiscalFixtures, RefreshDatabase;

    public function test_reads_pfx_and_extracts_cnpj(): void
    {
        $loaded = app(CertificateReader::class)->read($this->makePfx('11222333000181'), 'secret');

        $this->assertSame('11222333000181', $loaded->info->document);
        $this->assertTrue($loaded->info->validTo->isFuture());
    }

    public function test_wrong_password_is_reported(): void
    {
        $this->expectException(CertificateException::class);
        app(CertificateReader::class)->read($this->makePfx(), 'errada');
    }

    public function test_certificate_is_stored_encrypted_and_must_match_company(): void
    {
        $company = $this->makeCompany();
        $cert = app(CertificateService::class)->store($company, $this->makePfx(), 'secret', null, null);

        $raw = \DB::table('certificates')->where('id', $cert->id)->first();
        $this->assertStringNotContainsString('secret', $raw->password);
        $this->assertTrue($cert->is_active);

        $this->expectException(CertificateException::class);
        app(CertificateService::class)->store($company, $this->makePfx('99888777000100'), 'secret', null, null);
    }

    public function test_renewed_certificate_becomes_active(): void
    {
        $company = $this->makeCompany();
        $old = app(CertificateService::class)->store($company, $this->makePfx(days: 30), 'secret', null, null);
        $new = app(CertificateService::class)->store($company, $this->makePfx(days: 400), 'secret', null, null);

        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($new->fresh()->is_active);
        $this->assertSame(1, Certificate::withoutGlobalScopes()->where('is_active', true)->count());
    }

    public function test_dps_is_built_with_valid_id_and_signature(): void
    {
        $company = $this->makeCompany();
        $invoice = Invoice::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'status' => InvoiceStatus::Draft,
            'driver' => 'fake',
            'environment' => 'homologacao',
            'competence' => '2026-11-01',
            'dps_series' => '1',
            'dps_number' => 42,
            'dps_id' => DpsBuilder::dpsId($company, '1', 42),
            'taker_name' => 'João da Silva',
            'taker_document' => '52998224725',
            'national_tax_code' => '100501',
            'description' => 'Taxa de serviço',
            'amount_cents' => 1500,
        ]);

        $this->assertSame(45, strlen($invoice->dps_id));
        $this->assertSame('DPS3550308211222333000181000010000000000000'.'42', $invoice->dps_id);

        $xml = app(DpsBuilder::class)->build($invoice, $company);
        $loaded = app(CertificateReader::class)->read($this->makePfx(), 'secret');
        $signer = new XmlSigner('sha256');
        $signed = $signer->sign($xml, 'infDPS', $loaded);

        $this->assertTrue($signer->verify($signed, 'infDPS'));
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $signed);

        $dom = new DOMDocument;
        $dom->loadXML($signed);
        $this->assertSame('15.00', $dom->getElementsByTagName('vServ')->item(0)->textContent);
        $this->assertSame('52998224725', $dom->getElementsByTagName('CPF')->item(0)->textContent);
        $this->assertSame('2', $dom->getElementsByTagName('tpAmb')->item(0)->textContent);
        $this->assertSame('3', $dom->getElementsByTagName('opSimpNac')->item(0)->textContent);

        // ME/EPP: totTrib só com pTotTribSN (indTotTrib gera E0712), mesmo sem apuração
        $this->assertSame(0, $dom->getElementsByTagName('indTotTrib')->length);
        $this->assertNotSame('', $dom->getElementsByTagName('pTotTribSN')->item(0)?->textContent ?? '');

        // Adulterar o valor invalida a assinatura
        $this->assertFalse($signer->verify(str_replace('<vServ>15.00</vServ>', '<vServ>1.00</vServ>', $signed), 'infDPS'));
    }
}
