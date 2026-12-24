<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Exporta, num .zip, os XMLs das NFS-e de uma competência para a contabilidade:
 *
 *   autorizadas/NFSe-<número>-<chave>.xml
 *   canceladas/NFSe-<número>-<chave>.xml          (a nota, que continua existindo)
 *   canceladas/Pedido-cancelamento-<número>.xml   (o pedido de cancelamento enviado)
 *   resumo.csv                                    (uma linha por nota; abre no Excel)
 *
 * Usa as notas da empresa corrente (escopo global do model).
 */
class InvoiceXmlExporter
{
    /** @return string caminho do .zip temporário (apague depois de enviar) */
    public function export(CarbonImmutable $competence): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('A extensão "zip" do PHP não está ativa no servidor.');
        }

        $invoices = $this->invoices($competence);
        if ($invoices->isEmpty()) {
            throw new RuntimeException('Nenhuma nota autorizada ou cancelada em '.$competence->format('m/Y').'.');
        }

        $path = tempnam(sys_get_temp_dir(), 'nfse-zip-');
        if ($path === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o arquivo .zip.');
        }

        $disk = Storage::disk(config('nfse.disk'));
        $rows = [];

        foreach ($invoices as $invoice) {
            $folder = $invoice->status === InvoiceStatus::Cancelled ? 'canceladas' : 'autorizadas';
            $name = 'NFSe-'.($invoice->nfse_number ?: 'sem-numero').'-'.($invoice->access_key ?: $invoice->uuid);
            $note = '';

            if ($invoice->nfse_xml_path && $disk->exists($invoice->nfse_xml_path)) {
                $zip->addFromString("{$folder}/{$name}.xml", (string) $disk->get($invoice->nfse_xml_path));
            } else {
                $note = 'XML da NFS-e não encontrado';
            }

            if ($invoice->status === InvoiceStatus::Cancelled && ($cancel = $this->cancellationRequest($invoice)) !== null) {
                $zip->addFromString("canceladas/Pedido-cancelamento-{$invoice->nfse_number}.xml", (string) $disk->get($cancel));
            }

            $rows[] = $this->row($invoice, $note);
        }

        $zip->addFromString('resumo.csv', $this->csv($rows));
        $zip->close();

        return $path;
    }

    public function fileName(CarbonImmutable $competence): string
    {
        return 'NFSe-'.$competence->format('Y-m').'.zip';
    }

    /** @return Collection<int, Invoice> */
    private function invoices(CarbonImmutable $competence): Collection
    {
        return Invoice::query()
            ->whereDate('competence', $competence->startOfMonth()->toDateString())
            ->whereIn('status', [InvoiceStatus::Authorized, InvoiceStatus::Cancelled])
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();
    }

    /** O pedido de cancelamento é gravado como "<uuid>-cancelamento-<data>.xml" na pasta da competência. */
    private function cancellationRequest(Invoice $invoice): ?string
    {
        $dir = sprintf('nfse/%d/%s', $invoice->company_id, $invoice->competence->format('Y/m'));
        $files = collect(Storage::disk(config('nfse.disk'))->files($dir))
            ->filter(fn (string $file) => str_starts_with(basename($file), $invoice->uuid.'-cancelamento-'))
            ->sort()
            ->values();

        return $files->last();
    }

    /** @return list<string> */
    private function row(Invoice $invoice, string $note): array
    {
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '');

        return [
            (string) $invoice->nfse_number,
            (string) $invoice->access_key,
            $invoice->issued_at?->format('d/m/Y H:i') ?? '',
            $invoice->competence->format('m/Y'),
            $invoice->status->label(),
            $invoice->cancelled_at?->format('d/m/Y H:i') ?? '',
            (string) $invoice->taker_name,
            (string) $invoice->taker_document,
            $money((int) $invoice->amount_cents),
            number_format((float) $invoice->iss_rate, 2, ',', ''),
            $money((int) $invoice->iss_amount_cents),
            $invoice->iss_withheld ? 'Sim' : 'Não',
            $note,
        ];
    }

    /** CSV com ";" e BOM UTF-8, para abrir direto no Excel em português. */
    private function csv(array $rows): string
    {
        $header = ['Nº NFS-e', 'Chave de acesso', 'Emissão', 'Competência', 'Status', 'Cancelada em', 'Tomador',
            'CPF/CNPJ', 'Valor (R$)', 'Alíquota ISS (%)', 'Valor ISS (R$)', 'ISS retido', 'Observação'];

        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new RuntimeException('Não foi possível gerar o resumo.');
        }
        fwrite($out, "\xEF\xBB\xBF");
        foreach ([$header, ...$rows] as $line) {
            fputcsv($out, $line, ';', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
