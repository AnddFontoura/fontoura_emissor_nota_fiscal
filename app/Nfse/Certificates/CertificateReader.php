<?php

namespace App\Nfse\Certificates;

use App\Models\Certificate;
use App\Nfse\Support\Document;
use Carbon\CarbonImmutable;

/** Abre arquivos PKCS#12 (.pfx/.p12) de certificados A1 ICP-Brasil. */
class CertificateReader
{
    public function __construct(private readonly LegacyPkcs12Reader $legacyReader) {}

    public function read(string $pfxBinary, string $password): LoadedCertificate
    {
        $bag = [];
        $legacyFormat = false;

        if (! openssl_pkcs12_read($pfxBinary, $bag, $password)) {
            $errors = '';
            while ($msg = openssl_error_string()) {
                $errors .= $msg."\n";
            }

            if (str_contains($errors, 'mac verify failure')) {
                throw new CertificateException('Senha do certificado incorreta.');
            }

            // OpenSSL 3 sem o provider "legacy" (hospedagem compartilhada) não
            // decifra RC2/3DES, comuns nos A1 das ACs brasileiras: lê em PHP puro.
            if (! str_contains($errors, 'unsupported')) {
                throw new CertificateException('Não foi possível abrir o certificado. Verifique se é um A1 (.pfx/.p12) válido.');
            }

            $bag = $this->legacyReader->read($pfxBinary, $password);
            $legacyFormat = true;
        }

        $info = $this->inspect($bag['cert']);

        return new LoadedCertificate(
            certificatePem: $bag['cert'],
            privateKeyPem: $bag['pkey'],
            chain: array_values($bag['extracerts'] ?? []),
            info: $info,
            legacyFormat: $legacyFormat,
        );
    }

    /**
     * Regrava o certificado num PKCS#12 moderno (AES/PBKDF2, padrão do OpenSSL 3),
     * com a mesma senha, para não depender do fallback legado nas próximas leituras.
     */
    public function export(LoadedCertificate $certificate, string $password): string
    {
        $pfx = '';
        $ok = openssl_pkcs12_export(
            $certificate->certificatePem,
            $pfx,
            $certificate->privateKey(),
            $password,
            $certificate->chain === [] ? [] : ['extracerts' => $certificate->chain],
        );

        if (! $ok || $pfx === '') {
            throw new CertificateException('Não foi possível converter o certificado.');
        }

        return $pfx;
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
