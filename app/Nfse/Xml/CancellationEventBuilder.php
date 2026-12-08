<?php

namespace App\Nfse\Xml;

use App\Models\Company;
use App\Models\Invoice;
use App\Nfse\Support\Document;
use Carbon\CarbonImmutable;
use DOMDocument;

/**
 * Pedido de registro do evento 101101 — Cancelamento de NFS-e.
 * cMotivo: 1 = erro na emissão, 2 = serviço não prestado, 9 = outros.
 */
class CancellationEventBuilder
{
    public const EVENT_CODE = '101101';

    public function build(Invoice $invoice, Company $company, int $reasonCode, string $reason): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $ns = DpsBuilder::NS;
        $el = function ($parent, string $name, ?string $value = null) use ($dom, $ns) {
            $node = $dom->createElementNS($ns, $name);
            if ($value !== null) {
                $node->appendChild($dom->createTextNode($value));
            }
            $parent->appendChild($node);

            return $node;
        };

        $root = $dom->createElementNS($ns, 'pedRegEvento');
        $root->setAttribute('versao', config('nfse.event_version'));
        $dom->appendChild($root);

        $inf = $el($root, 'infPedReg');
        $inf->setAttribute('Id', 'PRE'.$invoice->access_key.self::EVENT_CODE);

        $el($inf, 'tpAmb', (string) $invoice->environment->code());
        $el($inf, 'verAplic', config('nfse.app_version'));
        $el($inf, 'dhEvento', CarbonImmutable::now('America/Sao_Paulo')->subMinute()->format('Y-m-d\TH:i:sP'));
        $el($inf, 'CNPJAutor', Document::digits($company->cnpj));
        $el($inf, 'chNFSe', $invoice->access_key);
        $el($inf, 'nPedRegEvento', '1');

        $event = $el($inf, 'e'.self::EVENT_CODE);
        $el($event, 'xDesc', 'Cancelamento de NFS-e');
        $el($event, 'cMotivo', (string) $reasonCode);
        $el($event, 'xMotivo', mb_substr(trim($reason), 0, 255));

        return $dom->saveXML($dom->documentElement) ?: '';
    }
}
