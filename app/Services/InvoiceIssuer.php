<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\RevenueEntryStatus;
use App\Enums\TaxRegime;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\RevenueEntry;
use App\Models\TaxAssessment;
use App\Nfse\Certificates\CertificateException;
use App\Nfse\Certificates\CertificateReader;
use App\Nfse\Certificates\LoadedCertificate;
use App\Nfse\GatewayResult;
use App\Nfse\NfseManager;
use App\Nfse\Xml\CancellationEventBuilder;
use App\Nfse\Xml\DpsBuilder;
use App\Nfse\Xml\XmlSigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Orquestra o ciclo de vida da nota na Sefin: emissão, recuperação após
 * timeout, cancelamento e download do DANFSe.
 */
class InvoiceIssuer
{
    public function __construct(
        private readonly NfseManager $nfse,
        private readonly CertificateReader $certificates,
        private readonly DpsBuilder $dpsBuilder,
        private readonly CancellationEventBuilder $cancellationBuilder,
    ) {}

    /** Emite a nota. Retorna o resultado do gateway (ou null se nada a fazer). */
    public function issue(Invoice $invoice): ?GatewayResult
    {
        if ($invoice->status->isFinal()) {
            return null;
        }

        $company = Company::findOrFail($invoice->company_id);

        if ($invoice->amount_cents <= 0) {
            $this->fail($invoice, InvoiceStatus::Rejected, 'Valor do serviço deve ser maior que zero.');

            return null;
        }

        try {
            [$certificate, $loaded] = $this->certificateFor($company);
        } catch (RuntimeException $e) {
            $this->fail($invoice, InvoiceStatus::Error, $e->getMessage());

            return null;
        }

        $gateway = $this->nfse->driver($invoice->driver);

        // 1) Já houve tentativa? A DPS pode ter sido processada e a resposta se
        //    perdido (timeout). Consulta antes de reenviar para não duplicar.
        if ($invoice->dps_id && $invoice->attempts > 0) {
            $existing = $gateway->findByDps($invoice, $loaded);
            if ($existing->success && $existing->accessKey) {
                $this->authorize($invoice, $existing, $certificate, 'NFS-e localizada pela DPS (recuperação após falha de comunicação).');

                return $existing;
            }
        }

        // 2) Numeração: reservada uma única vez. Se a DPS for rejeitada, o mesmo
        //    número é reutilizado no reenvio (nenhuma NFS-e foi gerada com ele).
        if (! $invoice->dps_number) {
            $number = $company->reserveDpsNumber();
            $invoice->forceFill([
                'dps_series' => $company->dps_series,
                'dps_number' => $number,
                'dps_id' => DpsBuilder::dpsId($company, $company->dps_series, $number),
                'environment' => $company->nfse_environment,
                'driver' => $company->nfse_driver,
            ])->save();
        }

        // 3) Monta, assina e guarda a DPS
        $xml = $this->dpsBuilder->build($invoice, $company, simplesTaxRate: $this->simplesRate($company));
        $signed = $this->signer()->sign($xml, 'infDPS', $loaded);
        $dpsPath = $this->store($invoice, 'dps', $signed);

        $invoice->forceFill([
            'status' => InvoiceStatus::Processing,
            'certificate_id' => $certificate->id,
            'dps_xml_path' => $dpsPath,
            'attempts' => $invoice->attempts + 1,
            'last_attempt_at' => now(),
        ])->save();

        // 4) Envia
        $result = $gateway->emit($invoice, $signed, $loaded);

        if ($result->success) {
            $this->authorize($invoice, $result, $certificate);
        } else {
            $this->fail(
                $invoice,
                $result->retryable ? InvoiceStatus::Error : InvoiceStatus::Rejected,
                $result->summary(),
                $result,
            );
        }

        return $result;
    }

    /**
     * Cancela uma NFS-e autorizada. As receitas voltam a "pendente" (podem ser
     * faturadas de novo), exceto as estornadas.
     *
     * @param  int  $reasonCode  1 = erro na emissão, 2 = serviço não prestado, 9 = outros
     */
    public function cancel(Invoice $invoice, int $reasonCode, string $reason): GatewayResult
    {
        if ($invoice->status !== InvoiceStatus::Authorized || ! $invoice->access_key) {
            throw new RuntimeException('Somente notas autorizadas podem ser canceladas.');
        }

        $company = Company::findOrFail($invoice->company_id);
        [, $loaded] = $this->certificateFor($company);

        $xml = $this->cancellationBuilder->build($invoice, $company, $reasonCode, $reason);
        $signed = $this->signer()->sign($xml, 'infPedReg', $loaded);
        $this->store($invoice, 'cancelamento', $signed);

        $result = $this->nfse->driver($invoice->driver)->cancel($invoice, $signed, $loaded);

        if (! $result->success) {
            $invoice->log('cancellation', false, $result->summary(), $result->raw ?: null, $result->httpStatus);

            return $result;
        }

        DB::transaction(function () use ($invoice, $reason) {
            $invoice->update([
                'status' => InvoiceStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'needs_cancellation' => false,
            ]);

            $this->releaseEntries($invoice);
        });

        $invoice->log('cancellation', true, 'NFS-e cancelada: '.$reason, $result->raw ?: null, $result->httpStatus);

        return $result;
    }

    /** Descarta uma nota que nunca foi autorizada, devolvendo as receitas para "pendente". */
    public function discard(Invoice $invoice): void
    {
        if (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Rejected, InvoiceStatus::Error], true)) {
            throw new RuntimeException('Só é possível descartar notas em rascunho, rejeitadas ou com erro.');
        }

        DB::transaction(function () use ($invoice) {
            $this->releaseEntries($invoice);
            $invoice->delete();
        });
    }

    public function danfse(Invoice $invoice): ?string
    {
        $company = Company::findOrFail($invoice->company_id);
        [, $loaded] = $this->certificateFor($company);

        return $this->nfse->driver($invoice->driver)->danfse($invoice, $loaded);
    }

    /** @return array{Certificate, LoadedCertificate} */
    private function certificateFor(Company $company): array
    {
        $certificate = Certificate::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderByDesc('valid_to')
            ->first();

        if (! $certificate) {
            throw new RuntimeException('Empresa sem certificado digital ativo.');
        }
        if ($certificate->isExpired()) {
            throw new RuntimeException('O certificado digital ativo venceu em '.$certificate->valid_to->format('d/m/Y').'.');
        }

        try {
            return [$certificate, $this->certificates->load($certificate)];
        } catch (CertificateException $e) {
            throw new RuntimeException('Certificado ativo ilegível: '.$e->getMessage(), previous: $e);
        }
    }

    private function authorize(Invoice $invoice, GatewayResult $result, Certificate $certificate, ?string $message = null): void
    {
        $invoice->forceFill([
            'status' => InvoiceStatus::Authorized,
            'certificate_id' => $certificate->id,
            'access_key' => $result->accessKey,
            'nfse_number' => $result->nfseNumber,
            'issued_at' => now(),
            'nfse_xml_path' => $result->nfseXml ? $this->store($invoice, 'nfse', $result->nfseXml) : $invoice->nfse_xml_path,
            'messages' => $result->messages ?: null,
        ])->save();

        $invoice->log('emission', true, $message ?? 'NFS-e autorizada. Chave '.$result->accessKey, $result->raw ?: null, $result->httpStatus);
    }

    private function fail(Invoice $invoice, InvoiceStatus $status, string $message, ?GatewayResult $result = null): void
    {
        $invoice->forceFill([
            'status' => $status,
            'messages' => $result?->messages ?: [['code' => null, 'message' => $message]],
        ])->save();

        $invoice->log('emission', false, $message, $result?->raw ?: null, $result?->httpStatus);
    }

    private function releaseEntries(Invoice $invoice): void
    {
        RevenueEntry::withoutGlobalScopes()->where('invoice_id', $invoice->id)
            ->where('status', RevenueEntryStatus::Invoiced)
            ->update(['status' => RevenueEntryStatus::Pending, 'invoice_id' => null]);

        RevenueEntry::withoutGlobalScopes()->where('invoice_id', $invoice->id)
            ->update(['invoice_id' => null]);
    }

    /** Alíquota efetiva da última apuração do Simples (Lei da Transparência). */
    private function simplesRate(Company $company): ?float
    {
        if ($company->tax_regime !== TaxRegime::SimplesNacional) {
            return null;
        }

        $rate = TaxAssessment::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereNotNull('effective_rate')
            ->orderByDesc('competence')
            ->value('effective_rate');

        return $rate !== null ? round((float) $rate, 2) : null;
    }

    private function signer(): XmlSigner
    {
        return new XmlSigner(config('nfse.signature_algorithm'));
    }

    private function store(Invoice $invoice, string $kind, string $xml): string
    {
        $path = sprintf(
            'nfse/%d/%s/%s-%s-%s.xml',
            $invoice->company_id,
            $invoice->competence->format('Y/m'),
            $invoice->uuid,
            $kind,
            now()->format('YmdHis'),
        );

        Storage::disk(config('nfse.disk'))->put($path, $xml);

        return $path;
    }
}
