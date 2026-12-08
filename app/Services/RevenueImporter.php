<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\MissingDocumentPolicy;
use App\Enums\RevenueEntryStatus;
use App\Enums\ValueBasis;
use App\Models\RevenueEntry;
use App\Models\RevenueSource;
use App\Nfse\Support\Document;
use App\Sources\SourceManager;
use App\Sources\SourceRecord;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Importa a receita da plataforma de uma origem para revenue_entries.
 * Idempotente (chave: origem + id externo) e incremental (cursor).
 */
class RevenueImporter
{
    private const CHUNK = 500;

    /** Estados da transação na origem que significam "dinheiro devolvido". */
    private const REVERSED_STATUSES = ['refunded', 'failed', 'cancelled', 'chargeback'];

    /** Janela, em dias, para reconferir estornos de receitas já importadas. */
    private const REFRESH_WINDOW_DAYS = 120;

    public function __construct(private readonly SourceManager $sources) {}

    /** @return array{imported: int, skipped: int, refunded: int, flagged: int} */
    public function sync(RevenueSource $source): array
    {
        $driver = $this->sources->for($source);
        $stats = ['imported' => 0, 'skipped' => 0, 'refunded' => 0, 'flagged' => 0];

        try {
            do {
                $records = $driver->fetch($source, (int) $source->cursor, self::CHUNK);

                DB::transaction(function () use ($records, $source, &$stats) {
                    foreach ($records as $record) {
                        $entry = $this->store($source, $record);
                        if ($entry->wasRecentlyCreated) {
                            $stats['imported']++;
                            $entry->status === RevenueEntryStatus::Skipped && $stats['skipped']++;
                        }
                        $source->cursor = max((int) $source->cursor, (int) $record->externalId);
                    }
                    $source->save();
                });
            } while (count($records) === self::CHUNK);

            [$stats['refunded'], $stats['flagged']] = $this->refreshStatuses($source);

            $source->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        } catch (Throwable $e) {
            $source->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();

            throw $e;
        }

        return $stats;
    }

    private function store(RevenueSource $source, SourceRecord $record): RevenueEntry
    {
        $taxable = $source->value_basis === ValueBasis::NetProfit ? $record->netProfitCents : $record->platformFeeCents;
        [$status, $reason] = $this->classify($source, $record, $taxable);

        return RevenueEntry::withoutGlobalScopes()->firstOrCreate(
            ['revenue_source_id' => $source->id, 'external_id' => $record->externalId],
            [
                'company_id' => $source->company_id,
                'external_transaction_id' => $record->transactionId,
                'revenue_type' => $record->revenueType,
                'description' => $record->description ? mb_substr($record->description, 0, 255) : null,
                'occurred_at' => $record->occurredAt,
                'competence' => $record->occurredAt->startOfMonth()->toDateString(),
                'payer_external_id' => $record->payerExternalId,
                'payer_name' => $record->payerName,
                'payer_document' => $record->payerDocument,
                'payer_email' => $record->payerEmail,
                'gross_amount_cents' => $record->grossAmountCents,
                'platform_fee_cents' => $record->platformFeeCents,
                'bank_fee_cents' => $record->bankFeeCents,
                'net_profit_cents' => $record->netProfitCents,
                'taxable_amount_cents' => $taxable,
                'status' => $status,
                'status_reason' => $reason,
                'source_status' => $record->sourceStatus,
                'raw' => $record->raw,
            ],
        );
    }

    /** @return array{RevenueEntryStatus, string|null} */
    private function classify(RevenueSource $source, SourceRecord $record, int $taxable): array
    {
        if (in_array($record->sourceStatus, self::REVERSED_STATUSES, true)) {
            return [RevenueEntryStatus::Refunded, 'Transação estornada na origem'];
        }

        if ($taxable <= 0) {
            return [RevenueEntryStatus::Skipped, 'Valor tributável zero ou negativo'];
        }

        if (Document::normalize($record->payerDocument) === null && $source->missing_document_policy === MissingDocumentPolicy::Skip) {
            return [RevenueEntryStatus::Skipped, 'Pagador sem CPF/CNPJ válido'];
        }

        return [RevenueEntryStatus::Pending, null];
    }

    /**
     * Reconfere na origem receitas recentes ainda não canceladas. Estornadas:
     * pendentes viram "estornadas"; faturadas marcam a nota para cancelamento
     * (decisão humana — a nota pode conter outras receitas do mês).
     *
     * @return array{int, int}
     */
    private function refreshStatuses(RevenueSource $source): array
    {
        $refunded = 0;
        $flagged = 0;
        $driver = $this->sources->for($source);

        RevenueEntry::withoutGlobalScopes()
            ->where('revenue_source_id', $source->id)
            ->whereIn('status', [RevenueEntryStatus::Pending, RevenueEntryStatus::Invoiced, RevenueEntryStatus::Skipped])
            ->where('occurred_at', '>=', now()->subDays(self::REFRESH_WINDOW_DAYS))
            ->whereNotNull('external_transaction_id')
            ->chunkById(500, function ($entries) use ($driver, $source, &$refunded, &$flagged) {
                $ids = array_values(array_map('strval', $entries->pluck('external_transaction_id')->all()));
                $statuses = $driver->statuses($source, $ids);

                foreach ($entries as $entry) {
                    $status = $statuses[$entry->external_transaction_id] ?? null;
                    if (! in_array($status, self::REVERSED_STATUSES, true)) {
                        continue;
                    }

                    $wasInvoiced = $entry->status === RevenueEntryStatus::Invoiced;
                    $entry->update([
                        'status' => RevenueEntryStatus::Refunded,
                        'status_reason' => 'Transação estornada na origem',
                        'source_status' => $status,
                    ]);
                    $refunded++;

                    if ($wasInvoiced && $entry->invoice_id) {
                        $invoice = $entry->invoice()->withoutGlobalScopes()->first();
                        if ($invoice && $invoice->status === InvoiceStatus::Authorized) {
                            $invoice->update(['needs_cancellation' => true]);
                            $invoice->log('status', false, "Receita #{$entry->external_id} estornada na origem: avaliar cancelamento/substituição da nota.");
                            $flagged++;
                        }
                    }
                }
            });

        return [$refunded, $flagged];
    }
}
