<?php

namespace Tests\Unit;

use App\Nfse\Certificates\CertificateException;
use App\Nfse\Certificates\CertificateReader;
use App\Nfse\Certificates\LegacyPkcs12Reader;
use Tests\TestCase;

/**
 * Certificados A1 com algoritmos legados (cert em RC2-40, chave em 3DES), que o
 * OpenSSL 3 sem o provider "legacy" não abre (caso da Hostinger).
 * Fixture gerado com: openssl pkcs12 -export -legacy (senha "secret", AC TESTE na cadeia).
 */
class LegacyPkcs12ReaderTest extends TestCase
{
    private function fixture(): string
    {
        return (string) file_get_contents(base_path('tests/fixtures/certificates/legacy-rc2-3des.pfx'));
    }

    public function test_reads_legacy_pfx_in_pure_php(): void
    {
        $bag = (new LegacyPkcs12Reader)->read($this->fixture(), 'secret');

        $this->assertTrue(openssl_x509_check_private_key($bag['cert'], $bag['pkey']));
        $this->assertStringContainsString('11222333000181', openssl_x509_parse($bag['cert'])['subject']['CN']);
        $this->assertCount(1, $bag['extracerts']);
        $this->assertSame('AC TESTE', openssl_x509_parse($bag['extracerts'][0])['subject']['CN']);
    }

    public function test_matches_native_openssl_result(): void
    {
        if (! openssl_pkcs12_read($this->fixture(), $native, 'secret')) {
            $this->markTestSkipped('OpenSSL sem o provider legacy: não há como comparar com a leitura nativa.');
        }

        $bag = (new LegacyPkcs12Reader)->read($this->fixture(), 'secret');
        $publicKey = fn (string $pem) => openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'];

        $this->assertSame(trim($native['cert']), trim($bag['cert']));
        $this->assertSame($publicKey($native['pkey']), $publicKey($bag['pkey']));
        $this->assertSame(array_map('trim', $native['extracerts']), array_map('trim', $bag['extracerts']));
    }

    public function test_wrong_password_fails(): void
    {
        $this->expectException(CertificateException::class);

        (new LegacyPkcs12Reader)->read($this->fixture(), 'errada');
    }

    public function test_garbage_is_rejected(): void
    {
        $this->expectException(CertificateException::class);

        (new LegacyPkcs12Reader)->read(random_bytes(512), 'secret');
    }

    public function test_export_produces_pfx_readable_by_the_reader(): void
    {
        $reader = app(CertificateReader::class);
        $loaded = $reader->read($this->fixture(), 'secret');

        $modern = $reader->export($loaded, 'secret');
        $reloaded = $reader->read($modern, 'secret');

        $this->assertFalse($reloaded->legacyFormat);
        $this->assertSame($loaded->info->thumbprint, $reloaded->info->thumbprint);
        $this->assertSame('11222333000181', $reloaded->info->document);
        $this->assertCount(1, $reloaded->chain);
    }
}
