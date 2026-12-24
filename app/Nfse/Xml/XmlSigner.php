<?php

namespace App\Nfse\Xml;

use App\Nfse\Certificates\LoadedCertificate;
use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Assinatura XMLDSig "enveloped" do elemento com atributo Id, no padrão usado
 * pela NFS-e Nacional (C14N 1.0, RSA + SHA-256 ou SHA-1). A <Signature> é
 * inserida como irmã do elemento assinado, ao final do elemento raiz.
 */
class XmlSigner
{
    private const DSIG_NS = 'http://www.w3.org/2000/09/xmldsig#';

    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    private const ALGORITHMS = [
        'sha256' => [
            'signature' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
            'digest' => 'http://www.w3.org/2001/04/xmlenc#sha256',
            'openssl' => OPENSSL_ALGO_SHA256,
        ],
        'sha1' => [
            'signature' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
            'digest' => 'http://www.w3.org/2000/09/xmldsig#sha1',
            'openssl' => OPENSSL_ALGO_SHA1,
        ],
    ];

    public function __construct(private readonly string $algorithm = 'sha256') {}

    public function sign(string $xml, string $tagName, LoadedCertificate $certificate): string
    {
        $alg = self::ALGORITHMS[$this->algorithm] ?? throw new RuntimeException("Algoritmo {$this->algorithm} não suportado.");

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;
        $dom->loadXML($xml, LIBXML_NOBLANKS);

        /** @var DOMElement|null $node */
        $node = $dom->getElementsByTagName($tagName)->item(0);
        if (! $node || ! $node->hasAttribute('Id')) {
            throw new RuntimeException("Elemento {$tagName} com atributo Id não encontrado para assinatura.");
        }

        $id = $node->getAttribute('Id');
        $digest = base64_encode(hash($this->algorithm, $node->C14N(false, false), true));

        $signature = $dom->createElementNS(self::DSIG_NS, 'Signature');
        $node->parentNode->appendChild($signature);

        $signedInfo = $dom->createElementNS(self::DSIG_NS, 'SignedInfo');
        $signature->appendChild($signedInfo);
        $this->child($dom, $signedInfo, 'CanonicalizationMethod', ['Algorithm' => self::C14N]);
        $this->child($dom, $signedInfo, 'SignatureMethod', ['Algorithm' => $alg['signature']]);

        $reference = $this->child($dom, $signedInfo, 'Reference', ['URI' => '#'.$id]);
        $transforms = $this->child($dom, $reference, 'Transforms');
        $this->child($dom, $transforms, 'Transform', ['Algorithm' => self::DSIG_NS.'enveloped-signature']);
        $this->child($dom, $transforms, 'Transform', ['Algorithm' => self::C14N]);
        $this->child($dom, $reference, 'DigestMethod', ['Algorithm' => $alg['digest']]);
        $this->child($dom, $reference, 'DigestValue', [], $digest);

        $signatureValue = '';
        if (! openssl_sign($signedInfo->C14N(false, false), $signatureValue, $certificate->privateKey(), $alg['openssl'])) {
            throw new RuntimeException('Falha ao assinar o XML: '.openssl_error_string());
        }

        $this->child($dom, $signature, 'SignatureValue', [], base64_encode($signatureValue));
        $keyInfo = $this->child($dom, $signature, 'KeyInfo');
        $x509Data = $this->child($dom, $keyInfo, 'X509Data');
        $this->child($dom, $x509Data, 'X509Certificate', [], $certificate->certificateBody());

        // A Sefin exige a declaração XML com encoding="UTF-8" (rejeição E1229).
        // loadXML() de um XML sem declaração zera $dom->encoding, então ela é fixada aqui.
        $dom->xmlVersion = '1.0';
        $dom->encoding = 'UTF-8';

        $signed = $dom->saveXML() ?: throw new RuntimeException('Falha ao serializar XML assinado.');

        return rtrim($signed, "\n");
    }

    /** Confere o DigestValue e a assinatura de um XML assinado (usado nos testes e diagnósticos). */
    public function verify(string $signedXml, string $tagName): bool
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = false;
        $dom->loadXML($signedXml, LIBXML_NOBLANKS);

        $signature = $dom->getElementsByTagNameNS(self::DSIG_NS, 'Signature')->item(0);
        $node = $dom->getElementsByTagName($tagName)->item(0);
        if (! $signature || ! $node) {
            return false;
        }

        $signedInfo = $signature->getElementsByTagNameNS(self::DSIG_NS, 'SignedInfo')->item(0);
        $digestValue = $signature->getElementsByTagNameNS(self::DSIG_NS, 'DigestValue')->item(0)?->textContent;
        $signatureValue = $signature->getElementsByTagNameNS(self::DSIG_NS, 'SignatureValue')->item(0)?->textContent;
        $certBody = $signature->getElementsByTagNameNS(self::DSIG_NS, 'X509Certificate')->item(0)?->textContent;

        $signature->parentNode->removeChild($signature);
        $digestOk = base64_encode(hash($this->algorithm, $node->C14N(false, false), true)) === $digestValue;
        $node->parentNode->appendChild($signature);

        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split((string) $certBody, 64, "\n")."-----END CERTIFICATE-----\n";
        $algo = self::ALGORITHMS[$this->algorithm]['openssl'];

        return $digestOk && openssl_verify($signedInfo->C14N(false, false), base64_decode((string) $signatureValue), $pem, $algo) === 1;
    }

    private function child(DOMDocument $dom, DOMElement $parent, string $name, array $attributes = [], ?string $value = null): DOMElement
    {
        $el = $dom->createElementNS(self::DSIG_NS, $name);
        if ($value !== null) {
            $el->appendChild($dom->createTextNode($value));
        }
        foreach ($attributes as $attr => $attrValue) {
            $el->setAttribute($attr, $attrValue);
        }
        $parent->appendChild($el);

        return $el;
    }
}
