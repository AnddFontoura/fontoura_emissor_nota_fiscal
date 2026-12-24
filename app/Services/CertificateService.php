<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Company;
use App\Nfse\Certificates\CertificateException;
use App\Nfse\Certificates\CertificateReader;
use Illuminate\Support\Facades\DB;

class CertificateService
{
    public function __construct(private readonly CertificateReader $reader) {}

    /**
     * Valida e guarda um A1. Regras: senha correta, não vencido e emitido para
     * o mesmo CNPJ-raiz da empresa (matriz ou filial).
     */
    public function store(Company $company, string $pfxBinary, string $password, ?string $alias, ?int $userId): Certificate
    {
        $loaded = $this->reader->read($pfxBinary, $password);
        $info = $loaded->info;

        // Arquivo com algoritmos legados (RC2/3DES): guarda já convertido para
        // AES, para a emissão não depender do fallback em PHP a cada leitura.
        if ($loaded->legacyFormat) {
            $pfxBinary = $this->reader->export($loaded, $password);
        }

        if ($info->validTo->isPast()) {
            throw new CertificateException('Este certificado venceu em '.$info->validTo->format('d/m/Y').'.');
        }

        if ($info->document && substr($info->document, 0, 8) !== substr($company->cnpj, 0, 8)) {
            throw new CertificateException("O certificado pertence ao documento {$info->document}, diferente do CNPJ da empresa.");
        }

        $exists = Certificate::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('thumbprint', $info->thumbprint)
            ->exists();
        if ($exists) {
            throw new CertificateException('Este certificado já foi enviado para esta empresa.');
        }

        return DB::transaction(function () use ($company, $pfxBinary, $password, $alias, $userId, $info) {
            $current = Certificate::withoutGlobalScopes()
                ->where('company_id', $company->id)->where('is_active', true)->first();

            // O novo assume se não houver ativo ou se vencer depois do atual (renovação).
            $activate = ! $current || $info->validTo->greaterThan($current->valid_to);

            $certificate = Certificate::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'alias' => $alias,
                'pfx' => base64_encode($pfxBinary),
                'password' => $password,
                'subject_name' => $info->subjectName,
                'issuer_name' => $info->issuerName,
                'document' => $info->document,
                'serial_number' => $info->serialNumber,
                'thumbprint' => $info->thumbprint,
                'valid_from' => $info->validFrom,
                'valid_to' => $info->validTo,
                'is_active' => false,
                'uploaded_by' => $userId,
            ]);

            if ($activate) {
                $this->activate($certificate);
            }

            AuditLog::record('certificate.uploaded', $certificate, ['subject' => $info->subjectName, 'valid_to' => $info->validTo->toDateString()]);

            return $certificate;
        });
    }

    public function activate(Certificate $certificate): void
    {
        if ($certificate->isExpired()) {
            throw new CertificateException('Não é possível ativar um certificado vencido.');
        }

        DB::transaction(function () use ($certificate) {
            Certificate::withoutGlobalScopes()
                ->where('company_id', $certificate->company_id)
                ->whereKeyNot($certificate->id)
                ->update(['is_active' => false]);

            $certificate->forceFill(['is_active' => true])->save();
        });
    }
}
