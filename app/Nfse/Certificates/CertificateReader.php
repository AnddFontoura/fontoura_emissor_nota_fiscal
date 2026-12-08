<?php

namespace App\Nfse\Certificates;

use App\Models\Certificate;
use App\Nfse\Support\Document;
use Carbon\CarbonImmutable;

/** Abre arquivos PKCS#12 (.pfx/.p12) de certificados A1 ICP-Brasil. */
class CertificateReader
{
    public function read(string $pfxBinary, string $password): LoadedCertificate
    {
        $bag = [];

        if (! openssl_pkcs12_read($pfxBinary, $bag, $password)) {
            $error = '';
            while ($msg = openssl_error_string()) {
                $error = $msg;
            }

            throw new CertificateException(
                str_contains($error, 'mac verify failure')
                    ? 'Senha do certificado incorreta.'
                    : 'Não foi possível abrir o certificado. Verifique se é um A1 (.pfx/.p12) válido.'
            );
        }

        $info = $this->inspect($bag['cert']);

        return new LoadedCertificate(
            certificatePem: $bag['cert'],
            privateKeyPem: $bag['pkey'],
            chain: array_values($bag['extracerts'] ?? []),
            info: $info,
        );
    }

    public function load(Certificate $certificate): LoadedCertificate
    {
        return $this->read($certificate->pfxBinary(), $certificate->password);
    }

    public function inspect(string $certificatePem): CertificateInfo
    {
        $data = openssl_x509_parse($certificatePem);

        if ($data === false) {
            throw new CertificateException('Certificado X.509 inválido.');
        }

        $subject = $data['subject']['CN'] ?? ($data['name'] ?? 'Desconhecido');
        $subject = is_array($subject) ? implode(' ', $subject) : $subject;
        $issuer = $data['issuer']['CN'] ?? null;
        $issuer = is_array($issuer) ? implode(' ', $issuer) : $issuer;

        return new CertificateInfo(
            subjectName: $subject,
            issuerName: $issuer,
            document: $this->extractDocument($subject, $data['extensions']['subjectAltName'] ?? ''),
            serialNumber: $data['serialNumberHex'] ?? ($data['serialNumber'] ?? null),
            thumbprint: (string) openssl_x509_fingerprint($certificatePem, 'sha1'),
            validFrom: CarbonImmutable::createFromTimestamp($data['validFrom_time_t']),
            validTo: CarbonImmutable::createFromTimestamp($data['validTo_time_t']),
        );
    }

    /**
     * e-CNPJ ICP-Brasil traz o CNPJ no CN ("RAZAO SOCIAL:12345678000199") e no
     * otherName OID 2.16.76.1.3.3 do subjectAltName. e-CPF usa 2.16.76.1.3.1.
     */
    private function extractDocument(string $commonName, string $subjectAltName): ?string
    {
        if (preg_match('/:(\d{14}|\d{11})$/', $commonName, $m)) {
            return $m[1];
        }

        if (preg_match('/2\.16\.76\.1\.3\.3[^0-9]*(\d{14})/', $subjectAltName, $m)) {
            return $m[1];
        }

        if (preg_match('/\b(\d{14})\b/', $commonName, $m) && Document::isCnpj($m[1])) {
            return $m[1];
        }

        return null;
    }
}
