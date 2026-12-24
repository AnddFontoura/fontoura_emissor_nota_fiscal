<?php

namespace App\Nfse\Certificates;

use OpenSSLAsymmetricKey;

/**
 * Certificado A1 aberto em memória: certificado (PEM), chave privada e cadeia.
 * Usado para assinar XML e para o mTLS com a API.
 */
final class LoadedCertificate
{
    /** @param  list<string>  $chain */
    public function __construct(
        public readonly string $certificatePem,
        public readonly string $privateKeyPem,
        public readonly array $chain,
        public readonly CertificateInfo $info,
        /** Arquivo original com algoritmos legados (RC2/3DES), lido pelo fallback em PHP. */
        public readonly bool $legacyFormat = false,
    ) {}

    public function privateKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private($this->privateKeyPem);

        if ($key === false) {
            throw new CertificateException('Chave privada do certificado inválida.');
        }

        return $key;
    }

    /** Conteúdo base64 do certificado (sem cabeçalhos), para o <X509Certificate>. */
    public function certificateBody(): string
    {
        return preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $this->certificatePem) ?? '';
    }

    /**
     * Grava certificado e chave em arquivos temporários (0600) pelo tempo do
     * callback — o cliente HTTP (cURL) exige arquivos para o mTLS — e os apaga
     * em seguida, mesmo em caso de erro.
     *
     * @template T
     *
     * @param  callable(string $certPath, string $keyPath): T  $callback
     * @return T
     */
    public function withTemporaryFiles(callable $callback): mixed
    {
        $dir = storage_path('app/private/tmp-certs');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $certPath = $dir.'/'.bin2hex(random_bytes(16)).'.pem';
        $keyPath = $dir.'/'.bin2hex(random_bytes(16)).'.pem';

        try {
            $old = umask(0077);
            file_put_contents($certPath, $this->certificatePem.implode("\n", $this->chain));
            file_put_contents($keyPath, $this->privateKeyPem);
            umask($old);

            return $callback($certPath, $keyPath);
        } finally {
            @unlink($certPath);
            @unlink($keyPath);
        }
    }
}
