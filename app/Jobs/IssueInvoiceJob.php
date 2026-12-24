<?php

namespace App\Jobs;

use App\Enums\InvoiceStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Services\InvoiceIssuer;
use App\Tenancy\CurrentCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use RuntimeException;

class IssueInvoiceJob implements ShouldQueue
{
    use Queueable;

    /** Falhas técnicas (rede, 5xx) são retentadas com espera crescente. */
    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(public int $invoiceId)
    {
        $this->onQueue(config('queue.queues.nfse'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('invoice-'.$this->invoiceId))->releaseAfter(30)->expireAfter(300)];
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(InvoiceIssuer $issuer, CurrentCompany $current): void
    {
        $invoice = Invoice::withoutGlobalScopes()->find($this->invoiceId);
        if (! $invoice || $invoice->status->isFinal()) {
            return;
        }

        $result = $current->runAs(Company::findOrFail($invoice->company_id), fn () => $issuer->issue($invoice));

        // Erro técnico: deixa a fila tentar de novo (a próxima tentativa consulta
        // a DPS antes de reenviar, então não há risco de nota duplicada).
        if ($result?->retryable && $this->attempts() < $this->tries) {
            throw new RuntimeException('Falha temporária na emissão: '.$result->summary());
        }
    }

    public function failed(?\Throwable $e): void
    {
        $invoice = Invoice::withoutGlobalScopes()->find($this->invoiceId);
        if ($invoice && ! $invoice->status->isFinal()) {
            $invoice->update(['status' => InvoiceStatus::Error]);
            $invoice->log('emission', false, 'Emissão abandonada após várias tentativas: '.$e?->getMessage());
        }
    }
}
