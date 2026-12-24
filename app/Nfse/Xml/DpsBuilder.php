<?php

namespace App\Nfse\Xml;

use App\Enums\TaxRegime;
use App\Models\Company;
use App\Models\Invoice;
use App\Nfse\Support\Document;
use App\Nfse\Support\Money;
use App\Tax\SimplesNacionalTable;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;

/**
 * Monta o XML da DPS (Declaração de Prestação de Serviço) do leiaute da
 * NFS-e Nacional (versão em config('nfse.dps_version')).
 *
 * A ordem dos elementos segue o XSD (sequence) — não reordene.
 * Valide sempre no ambiente de produção restrita antes de ir para produção:
 * regras municipais (alíquota, código de tributação, retenção) variam.
 */
class DpsBuilder
{
    public const NS = 'http://www.sped.fazenda.gov.br/nfse';

    private DOMDocument $dom;

    /**
     * Id da DPS: "DPS" + cLocEmi(7) + tipo de inscrição(1: 1=CPF, 2=CNPJ) +
     * inscrição federal(14) + série(5) + número(15) = 45 caracteres.
     */
    public static function dpsId(Company $company, string $series, int $number): string
    {
        return 'DPS'
            .str_pad($company->city_ibge_code, 7, '0', STR_PAD_LEFT)
            .'2'
            .str_pad(Document::digits($company->cnpj), 14, '0', STR_PAD_LEFT)
            .str_pad(Document::digits($series) ?: '1', 5, '0', STR_PAD_LEFT)
            .str_pad((string) $number, 15, '0', STR_PAD_LEFT);
    }

    /**
     * @param  float|null  $simplesTaxRate  alíquota efetiva do Simples (pTotTribSN), quando conhecida
     */
    public function build(Invoice $invoice, Company $company, ?CarbonImmutable $issuedAt = null, ?float $simplesTaxRate = null): string
    {
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $issuedAt ??= CarbonImmutable::now('America/Sao_Paulo')->subMinute();

        $root = $this->dom->createElementNS(self::NS, 'DPS');
        $root->setAttribute('versao', config('nfse.dps_version'));
        $this->dom->appendChild($root);

        $inf = $this->el($root, 'infDPS');
        $inf->setAttribute('Id', $invoice->dps_id);

        $this->el($inf, 'tpAmb', (string) $invoice->environment->code());
        $this->el($inf, 'dhEmi', $issuedAt->setTimezone('America/Sao_Paulo')->format('Y-m-d\TH:i:sP'));
        $this->el($inf, 'verAplic', config('nfse.app_version'));
        $this->el($inf, 'serie', (string) $invoice->dps_series);
        $this->el($inf, 'nDPS', (string) $invoice->dps_number);
        $this->el($inf, 'dCompet', $invoice->competence->format('Y-m-d'));
        $this->el($inf, 'tpEmit', '1'); // 1 = emitida pelo prestador
        $this->el($inf, 'cLocEmi', $company->city_ibge_code);

        $this->provider($inf, $company);
        $this->taker($inf, $invoice);
        $this->service($inf, $invoice, $company);
        $this->values($inf, $invoice, $company, $simplesTaxRate);

        return $this->dom->saveXML($this->dom->documentElement) ?: '';
    }

    private function provider(DOMElement $inf, Company $company): void
    {
        $prest = $this->el($inf, 'prest');
        $this->el($prest, 'CNPJ', Document::digits($company->cnpj));
        $this->optional($prest, 'IM', $company->municipal_registration);
        $this->optional($prest, 'fone', Document::digits($company->phone) ?: null);
        $this->optional($prest, 'email', $company->email);

        $reg = $this->el($prest, 'regTrib');
        $this->el($reg, 'opSimpNac', (string) $company->tax_regime->simplesOption());
        if ($company->tax_regime === TaxRegime::SimplesNacional) {
            // 1 = tributos federais e municipal apurados pelo Simples Nacional
            $this->el($reg, 'regApTribSN', '1');
        }
        $this->el($reg, 'regEspTrib', (string) $company->special_tax_regime);
    }

    private function taker(DOMElement $inf, Invoice $invoice): void
    {
        $document = Document::digits($invoice->taker_document);

        // Tomador não identificado: o grupo <toma> é opcional no leiaute.
        if ($document === '') {
            return;
        }

        $toma = $this->el($inf, 'toma');
        $this->el($toma, strlen($document) === 14 ? 'CNPJ' : 'CPF', $document);
        $this->el($toma, 'xNome', $this->clean($invoice->taker_name ?: 'Não informado', 300));
        $this->optional($toma, 'email', $invoice->taker_email);
    }

    private function service(DOMElement $inf, Invoice $invoice, Company $company): void
    {
        $serv = $this->el($inf, 'serv');

        $loc = $this->el($serv, 'locPrest');
        // Serviço digital prestado a partir do estabelecimento do prestador
        $this->el($loc, 'cLocPrestacao', $company->city_ibge_code);

        $cServ = $this->el($serv, 'cServ');
        $this->el($cServ, 'cTribNac', str_pad(Document::digits($invoice->national_tax_code), 6, '0', STR_PAD_LEFT));
        $this->optional($cServ, 'cTribMun', $invoice->municipal_tax_code);
        $this->el($cServ, 'xDescServ', $this->clean($invoice->description, 2000));
        $this->optional($cServ, 'cNBS', $invoice->nbs_code);
    }

    private function values(DOMElement $inf, Invoice $invoice, Company $company, ?float $simplesTaxRate): void
    {
        $valores = $this->el($inf, 'valores');

        $vServPrest = $this->el($valores, 'vServPrest');
        $this->el($vServPrest, 'vServ', Money::toDecimal($invoice->amount_cents));

        $trib = $this->el($valores, 'trib');
        $tribMun = $this->el($trib, 'tribMun');
        $this->el($tribMun, 'tribISSQN', '1'); // 1 = operação tributável
        $this->el($tribMun, 'tpRetISSQN', $invoice->iss_withheld ? '2' : '1'); // 1 = não retido, 2 = retido pelo tomador
        if (config('nfse.send_iss_rate') && (float) $invoice->iss_rate > 0) {
            $this->el($tribMun, 'pAliq', number_format((float) $invoice->iss_rate, 2, '.', ''));
        }

        $totTrib = $this->el($trib, 'totTrib');
        if ($company->tax_regime === TaxRegime::SimplesNacional) {
            // ME/EPP só pode informar pTotTribSN (indTotTrib é rejeitado: E0712).
            // Sem apuração ainda, usa a alíquota da 1ª faixa do anexo (efetiva = nominal).
            $rate = $simplesTaxRate
                ?? SimplesNacionalTable::ANNEX[$company->simples_annex ?: 'III'][0][0];
            $this->el($totTrib, 'pTotTribSN', number_format($rate, 2, '.', ''));
        } else {
            $this->el($totTrib, 'indTotTrib', '0'); // 0 = não informar valor aproximado
        }
    }

    private function el(DOMElement|DOMDocument $parent, string $name, ?string $value = null): DOMElement
    {
        $el = $this->dom->createElementNS(self::NS, $name);
        if ($value !== null) {
            // Dados vindos da origem (ex.: nome do tomador numa conexão latin1) podem não ser UTF-8.
            if (! mb_check_encoding($value, 'UTF-8')) {
                $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            }
            $el->appendChild($this->dom->createTextNode($value));
        }
        $parent->appendChild($el);

        return $el;
    }

    private function optional(DOMElement $parent, string $name, ?string $value): void
    {
        if ($value !== null && trim($value) !== '') {
            $this->el($parent, $name, trim($value));
        }
    }

    private function clean(string $text, int $max): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text) ?? '';

        return mb_substr(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 0, $max);
    }
}
