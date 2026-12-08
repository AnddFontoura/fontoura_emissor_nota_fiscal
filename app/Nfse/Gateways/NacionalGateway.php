<?php

namespace App\Nfse\Gateways;

use App\Models\Invoice;
use App\Nfse\Certificates\LoadedCertificate;
use App\Nfse\Contracts\NfseGateway;
use App\Nfse\GatewayResult;
use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Sistema Nacional NFS-e (Sefin Nacional + ADN). Autenticação por mTLS com o
 * certificado A1 da empresa; documentos trafegam em XML GZip + Base64 dentro
 * de JSON.
 *
 *  POST {sefin}/nfse                     emissão síncrona a partir da DPS
 *  GET  {sefin}/dps/{idDps}              descobre a chave de uma DPS já processada
 *  GET  {sefin}/nfse/{chave}             consulta a NFS-e
 *  POST {sefin}/nfse/{chave}/eventos     registra eventos (cancelamento)
 *  GET  {adn}/danfse/{chave}             PDF do DANFSe
 */
class NacionalGateway implements NfseGateway
{
    public function emit(Invoice $invoice, string $signedDpsXml, LoadedCertificate $certificate): GatewayResult
    {
        return $this->call($invoice, $certificate, function (PendingRequest $http, string $sefin) use ($signedDpsXml) {
            return $http->post("{$sefin}/nfse", ['dpsXmlGZipB64' => $this->pack($signedDpsXml)]);
        });
    }

    public function findByDps(Invoice $invoice, LoadedCertificate $certificate): GatewayResult
    {
        if (! $invoice->dps_id) {
            return new GatewayResult(success: false, notFound: true);
        }

        $found = $this->call($invoice, $certificate, fn (PendingRequest $http, string $sefin) => $http->get("{$sefin}/dps/{$invoice->dps_id}"));

        if (! $found->success || ! $found->accessKey) {
            return $found;
        }

        // Com a chave em mãos, baixa a NFS-e completa
        return $this->call($invoice, $certificate, fn (PendingRequest $http, string $sefin) => $http->get("{$sefin}/nfse/{$found->accessKey}"));
    }

    public function cancel(Invoice $invoice, string $signedEventXml, LoadedCertificate $certificate): GatewayResult
    {
        return $this->call($invoice, $certificate, function (PendingRequest $http, string $sefin) use ($invoice, $signedEventXml) {
            return $http->post("{$sefin}/nfse/{$invoice->access_key}/eventos", [
                'pedidoRegistroEventoXmlGZipB64' => $this->pack($signedEventXml),
            ]);
        });
    }

    public function danfse(Invoice $invoice, LoadedCertificate $certificate): ?string
    {
        if (! $invoice->access_key) {
            return null;
        }

        $adn = config("nfse.endpoints.{$invoice->environment->value}.adn");

        return $certificate->withTemporaryFiles(function (string $cert, string $key) use ($adn, $invoice) {
            $response = Http::timeout(config('nfse.http_timeout'))
                ->withOptions(['cert' => $cert, 'ssl_key' => $key])
                ->accept('application/pdf')
                ->get("{$adn}/danfse/{$invoice->access_key}");

            return $response->successful() ? $response->body() : null;
        });
    }

    /**
     * @param  callable(PendingRequest, string): Response  $request
     */
    private function call(Invoice $invoice, LoadedCertificate $certificate, callable $request): GatewayResult
    {
        $sefin = config("nfse.endpoints.{$invoice->environment->value}.sefin");

        try {
            $response = $certificate->withTemporaryFiles(function (string $cert, string $key) use ($request, $sefin) {
                $http = Http::timeout(config('nfse.http_timeout'))
                    ->connectTimeout(10)
                    ->acceptJson()
                    ->asJson()
                    ->withOptions(['cert' => $cert, 'ssl_key' => $key]);

                return $request($http, $sefin);
            });
        } catch (ConnectionException $e) {
            return GatewayResult::failure('Falha de comunicação com a Sefin Nacional: '.$e->getMessage(), retryable: true);
        }

        return $this->parse($response);
    }

    private function parse(Response $response): GatewayResult
    {
        $json = $response->json() ?? [];
        $status = $response->status();

        if ($response->successful()) {
            $xml = isset($json['nfseXmlGZipB64']) ? $this->unpack($json['nfseXmlGZipB64']) : null;

            return new GatewayResult(
                success: true,
                accessKey: $json['chaveAcesso'] ?? $this->tag($xml, 'chNFSe') ?? $this->accessKeyFromId($xml),
                nfseNumber: $this->tag($xml, 'nNFSe'),
                nfseXml: $xml,
                messages: $this->messages($json['alertas'] ?? []),
                httpStatus: $status,
                raw: $this->scrub($json),
            );
        }

        $messages = $this->messages($json['erros'] ?? $json['Erros'] ?? $json['erro'] ?? []);
        if ($messages === []) {
            $messages = [['code' => (string) $status, 'message' => $json['message'] ?? $json['title'] ?? mb_substr($response->body(), 0, 500) ?: 'Erro HTTP '.$status]];
        }

        return new GatewayResult(
            success: false,
            messages: $messages,
            httpStatus: $status,
            retryable: $status >= 500 || $status === 429 || $status === 408,
            notFound: $status === 404,
            raw: $this->scrub($json),
        );
    }

    /** @return list<array{code: string|null, message: string}> */
    private function messages(mixed $list): array
    {
        if (! is_array($list)) {
            return [];
        }
        if (isset($list['Codigo']) || isset($list['codigo']) || isset($list['Descricao']) || isset($list['descricao'])) {
            $list = [$list];
        }

        return array_values(array_map(function ($item) {
            $item = (array) $item;
            $message = trim(($item['Descricao'] ?? $item['descricao'] ?? $item['mensagem'] ?? '').' '.($item['Complemento'] ?? $item['complemento'] ?? ''));

            return [
                'code' => isset($item['Codigo']) || isset($item['codigo']) ? (string) ($item['Codigo'] ?? $item['codigo']) : null,
                'message' => $message !== '' ? $message : (string) json_encode($item, JSON_UNESCAPED_UNICODE),
            ];
        }, $list));
    }

    private function pack(string $xml): string
    {
        return base64_encode((string) gzencode($xml, 9));
    }

    private function unpack(string $b64): ?string
    {
        $bin = base64_decode($b64, true);

        return $bin === false ? null : (gzdecode($bin) ?: null);
    }

    private function tag(?string $xml, string $tag): ?string
    {
        if (! $xml) {
            return null;
        }
        $dom = new DOMDocument;
        if (! @$dom->loadXML($xml)) {
            return null;
        }

        return $dom->getElementsByTagName($tag)->item(0)?->textContent ?: null;
    }

    /** infNFSe Id = "NFS" + chave de acesso (50). */
    private function accessKeyFromId(?string $xml): ?string
    {
        if ($xml && preg_match('/Id="NFS(\d{50})"/', $xml, $m)) {
            return $m[1];
        }

        return null;
    }

    /** Remove o XML compactado (já salvo em disco) da resposta que vai para o log. */
    private function scrub(array $json): array
    {
        unset($json['nfseXmlGZipB64'], $json['eventoXmlGZipB64']);

        return $json;
    }
}
