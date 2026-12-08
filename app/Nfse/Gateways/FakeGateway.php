<?php

namespace App\Nfse\Gateways;

use App\Models\Invoice;
use App\Nfse\Certificates\LoadedCertificate;
use App\Nfse\Contracts\NfseGateway;
use App\Nfse\GatewayResult;

/**
 * Simulação local: autoriza toda DPS válida, gerando chave e número fictícios.
 * Útil para desenvolver, demonstrar e testar o fluxo sem a Sefin Nacional.
 * Uma descrição contendo "[rejeitar]" simula uma rejeição.
 */
class FakeGateway implements NfseGateway
{
    public function emit(Invoice $invoice, string $signedDpsXml, LoadedCertificate $certificate): GatewayResult
    {
        if (str_contains($invoice->description, '[rejeitar]')) {
            return GatewayResult::failure('Rejeição simulada pelo driver fake.', httpStatus: 400, messages: [
                ['code' => 'E0000', 'message' => 'Rejeição simulada pelo driver fake.'],
            ]);
        }

        return $this->authorized($invoice);
    }

    public function findByDps(Invoice $invoice, LoadedCertificate $certificate): GatewayResult
    {
        return new GatewayResult(success: false, notFound: true, httpStatus: 404);
    }

    public function cancel(Invoice $invoice, string $signedEventXml, LoadedCertificate $certificate): GatewayResult
    {
        return new GatewayResult(success: true, accessKey: $invoice->access_key, httpStatus: 201);
    }

    public function danfse(Invoice $invoice, LoadedCertificate $certificate): ?string
    {
        return null;
    }

    private function authorized(Invoice $invoice): GatewayResult
    {
        $key = substr(str_pad(preg_replace('/\D/', '', $invoice->dps_id ?? '').now()->format('ymdHis'), 50, '0'), 0, 50);
        $number = (string) $invoice->dps_number;
        $xml = '<NFSe xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.00"><infNFSe Id="NFS'.$key.'">'
            .'<nNFSe>'.$number.'</nNFSe><cStat>100</cStat><xObs>Documento SIMULADO — sem validade fiscal</xObs>'
            .'</infNFSe></NFSe>';

        return new GatewayResult(success: true, accessKey: $key, nfseNumber: $number, nfseXml: $xml, httpStatus: 201);
    }
}
