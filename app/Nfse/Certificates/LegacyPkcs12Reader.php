<?php

namespace App\Nfse\Certificates;

use phpseclib3\Crypt\RC2;
use phpseclib3\Crypt\TripleDES;
use Throwable;

/**
 * Leitor de PKCS#12 (.pfx/.p12) em PHP puro para os algoritmos legados
 * (RC2/3DES com PBE-SHA1), usados por muitas ACs brasileiras nos certificados A1.
 *
 * O OpenSSL 3 só lê esses arquivos com o provider "legacy" ativo. Em hospedagem
 * compartilhada (ex.: Hostinger) não dá para ativá-lo, e o openssl_pkcs12_read()
 * falha com "digital envelope routines::unsupported". Este leitor é o fallback.
 *
 * A integridade e a senha já foram verificadas pelo OpenSSL (o MAC é checado
 * antes da decifragem, e com algoritmos suportados pelo provider padrão).
 * Aqui só se decifram os "bags".
 *
 * Referência: RFC 7292 (PKCS #12) e RFC 5208 (PKCS #8).
 */
class LegacyPkcs12Reader
{
    private const OID_DATA = '1.2.840.113549.1.7.1';

    private const OID_ENCRYPTED_DATA = '1.2.840.113549.1.7.6';

    private const OID_KEY_BAG = '1.2.840.113549.1.12.10.1.1';

    private const OID_SHROUDED_KEY_BAG = '1.2.840.113549.1.12.10.1.2';

    private const OID_CERT_BAG = '1.2.840.113549.1.12.10.1.3';

    private const OID_X509_CERTIFICATE = '1.2.840.113549.1.9.22.1';

    /** PBE-SHA1 do PKCS#12: OID => [cifra, tamanho da chave em bits] */
    private const PBE_ALGORITHMS = [
        '1.2.840.113549.1.12.1.3' => ['3des', 192], // pbeWithSHAAnd3-KeyTripleDES-CBC
        '1.2.840.113549.1.12.1.4' => ['3des', 128], // pbeWithSHAAnd2-KeyTripleDES-CBC
        '1.2.840.113549.1.12.1.5' => ['rc2', 128],  // pbeWithSHAAnd128BitRC2-CBC
        '1.2.840.113549.1.12.1.6' => ['rc2', 40],   // pbeWithSHAAnd40BitRC2-CBC
    ];

    /**
     * Devolve no mesmo formato do openssl_pkcs12_read():
     * ['cert' => PEM, 'pkey' => PEM, 'extracerts' => list<PEM>].
     *
     * @return array{cert: string, pkey: string, extracerts: list<string>}
     */
    public function read(string $pfxBinary, string $password): array
    {
        try {
            [$certificates, $keys] = $this->parse($pfxBinary, $password);
        } catch (CertificateException $e) {
            throw $e;
        } catch (Throwable) {
            throw new CertificateException('Não foi possível abrir o certificado. Verifique se é um A1 (.pfx/.p12) válido.');
        }

        if ($certificates === [] || $keys === []) {
            throw new CertificateException('O arquivo não contém o certificado e a chave privada.');
        }

        // O certificado "principal" é o que corresponde à chave; o resto é a cadeia.
        foreach ($keys as $keyPem) {
            foreach ($certificates as $i => $certPem) {
                if (openssl_x509_check_private_key($certPem, $keyPem)) {
                    unset($certificates[$i]);

                    // Mesma ordem do openssl_pkcs12_read() (inversa à do arquivo)
                    return ['cert' => $certPem, 'pkey' => $keyPem, 'extracerts' => array_reverse(array_values($certificates))];
                }
            }
        }

        throw new CertificateException('A chave privada não corresponde a nenhum certificado do arquivo.');
    }

    /** @return array{0: list<string>, 1: list<string>} [certificados PEM, chaves PEM] */
    private function parse(string $pfx, string $password): array
    {
        // PFX ::= SEQUENCE { version, authSafe ContentInfo, macData OPTIONAL }
        $pfxSeq = $this->children($this->node($pfx));
        $authSafe = $this->contentInfoData($pfxSeq[1], $password);

        $certificates = [];
        $keys = [];

        // AuthenticatedSafe ::= SEQUENCE OF ContentInfo (cada um: data ou encryptedData)
        foreach ($this->children($this->node($authSafe)) as $contentInfo) {
            $safeContents = $this->contentInfoData($contentInfo, $password);

            // SafeContents ::= SEQUENCE OF SafeBag { bagId, [0] bagValue, attributes OPTIONAL }
            foreach ($this->children($this->node($safeContents)) as $bag) {
                $parts = $this->children($bag);
                $bagId = $this->oid($parts[0]);
                $value = $this->children($parts[1])[0];

                if ($bagId === self::OID_CERT_BAG && ($cert = $this->certBag($value)) !== null) {
                    $certificates[] = $cert;
                } elseif ($bagId === self::OID_KEY_BAG) {
                    $keys[] = $this->privateKeyPem($value['raw']);
                } elseif ($bagId === self::OID_SHROUDED_KEY_BAG) {
                    $keys[] = $this->privateKeyPem($this->shroudedKey($value, $password));
                }
                // CRL/secret bags: ignorados
            }
        }

        return [$certificates, $keys];
    }

    /** Conteúdo de um ContentInfo do tipo data ou encryptedData. */
    private function contentInfoData(array $contentInfo, string $password): string
    {
        $parts = $this->children($contentInfo);
        $type = $this->oid($parts[0]);
        $content = $this->children($parts[1])[0];

        if ($type === self::OID_DATA) {
            return $this->octets($content);
        }

        if ($type === self::OID_ENCRYPTED_DATA) {
            // EncryptedData ::= SEQUENCE { version, EncryptedContentInfo }
            // EncryptedContentInfo ::= SEQUENCE { contentType, algorithm, [0] IMPLICIT encryptedContent }
            $eci = $this->children($this->children($content)[1]);

            return $this->decrypt($eci[1], $this->octets($eci[2]), $password);
        }

        throw new CertificateException('Formato de PKCS#12 não suportado (conteúdo assinado/envelopado).');
    }

    /** CertBag ::= SEQUENCE { certId, [0] certValue OCTET STRING } */
    private function certBag(array $value): ?string
    {
        $parts = $this->children($value);

        if ($this->oid($parts[0]) !== self::OID_X509_CERTIFICATE) {
            return null;
        }

        $der = $this->octets($this->children($parts[1])[0]);

        return "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";
    }

    /** EncryptedPrivateKeyInfo ::= SEQUENCE { algorithm, encryptedData OCTET STRING } -> PrivateKeyInfo (DER) */
    private function shroudedKey(array $value, string $password): string
    {
        $parts = $this->children($value);

        return $this->decrypt($parts[0], $this->octets($parts[1]), $password);
    }

    private function privateKeyPem(string $privateKeyInfoDer): string
    {
        $pem = "-----BEGIN PRIVATE KEY-----\n".chunk_split(base64_encode($privateKeyInfoDer), 64, "\n")."-----END PRIVATE KEY-----\n";

        if (openssl_pkey_get_private($pem) === false) {
            throw new CertificateException('Chave privada do certificado inválida.');
        }

        return $pem;
    }

    /** Decifra com PBE-SHA1 do PKCS#12. $algorithm = AlgorithmIdentifier { OID, PBEParameter { salt, iterations } } */
    private function decrypt(array $algorithm, string $data, string $password): string
    {
        $parts = $this->children($algorithm);
        $oid = $this->oid($parts[0]);

        if (! isset(self::PBE_ALGORITHMS[$oid])) {
            throw new CertificateException("Algoritmo do certificado não suportado ({$oid}).");
        }

        [$name, $bits] = self::PBE_ALGORITHMS[$oid];
        $params = $this->children($parts[1]);
        $salt = $this->octets($params[0]);
        $iterations = (int) hexdec(bin2hex($params[1]['content']));

        $cipher = $name === 'rc2' ? new RC2('cbc') : new TripleDES('cbc');
        $cipher->setKeyLength($bits);
        // O phpseclib converte a senha para BMPString (UTF-16BE) byte a byte:
        // correto para senhas ASCII, que é o caso dos A1.
        $cipher->setPassword($password, 'pkcs12', 'sha1', $salt, $iterations);

        $plain = $cipher->decrypt($data);

        if ($plain === '') {
            throw new CertificateException('Senha do certificado incorreta.');
        }

        return $plain;
    }

    // ------------------------------------------------------------------
    // Leitor BER mínimo (PKCS#12 gerado no Windows usa BER: tamanho
    // indefinido e OCTET STRING "construída" em pedaços).
    // ------------------------------------------------------------------

    /**
     * @return array{tag: int, constructed: bool, content: string, raw: string}
     */
    private function node(string $data, int &$offset = 0): array
    {
        $start = $offset;
        $length = strlen($data);

        if ($offset + 2 > $length) {
            throw new CertificateException('Arquivo de certificado corrompido.');
        }

        $first = ord($data[$offset++]);
        $constructed = (bool) ($first & 0x20);
        $tag = $first & 0x1F;
        if ($tag === 0x1F) {
            throw new CertificateException('Arquivo de certificado corrompido.');
        }
        $tag |= $first & 0xC0; // mantém a classe (universal/contexto)

        $lenByte = ord($data[$offset++]);

        if ($lenByte === 0x80) {
            // Tamanho indefinido: filhos até o marcador 00 00
            $contentStart = $offset;
            while (substr($data, $offset, 2) !== "\x00\x00") {
                if ($offset >= $length) {
                    throw new CertificateException('Arquivo de certificado corrompido.');
                }
                $this->node($data, $offset);
            }
            $content = substr($data, $contentStart, $offset - $contentStart);
            $offset += 2;
        } else {
            if ($lenByte & 0x80) {
                $bytes = $lenByte & 0x7F;
                if ($bytes > 4) {
                    throw new CertificateException('Arquivo de certificado corrompido.');
                }
                $lenByte = (int) hexdec(bin2hex(substr($data, $offset, $bytes)));
                $offset += $bytes;
            }
            if ($offset + $lenByte > $length) {
                throw new CertificateException('Arquivo de certificado corrompido.');
            }
            $content = substr($data, $offset, $lenByte);
            $offset += $lenByte;
        }

        return [
            'tag' => $tag,
            'constructed' => $constructed,
            'content' => $content,
            'raw' => substr($data, $start, $offset - $start),
        ];
    }

    /** @return list<array{tag: int, constructed: bool, content: string, raw: string}> */
    private function children(array $node): array
    {
        if (! $node['constructed']) {
            throw new CertificateException('Arquivo de certificado corrompido.');
        }

        $children = [];
        $offset = 0;
        while ($offset < strlen($node['content'])) {
            $children[] = $this->node($node['content'], $offset);
        }

        return $children;
    }

    /** Bytes de uma OCTET STRING (primitiva ou construída, inclusive [0] IMPLICIT). */
    private function octets(array $node): string
    {
        if (! $node['constructed']) {
            return $node['content'];
        }

        return implode('', array_map(fn (array $child) => $this->octets($child), $this->children($node)));
    }

    private function oid(array $node): string
    {
        if ($node['tag'] !== 0x06) {
            throw new CertificateException('Arquivo de certificado corrompido.');
        }

        $bytes = array_values(unpack('C*', $node['content']) ?: []);
        $first = array_shift($bytes) ?? 0;
        $parts = [intdiv($first, 40), $first % 40];

        $value = 0;
        foreach ($bytes as $byte) {
            $value = ($value << 7) | ($byte & 0x7F);
            if (! ($byte & 0x80)) {
                $parts[] = $value;
                $value = 0;
            }
        }

        return implode('.', $parts);
    }
}
