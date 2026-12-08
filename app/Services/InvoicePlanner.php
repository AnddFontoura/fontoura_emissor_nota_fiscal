<?php

namespace App\Services;

use App\Enums\InvoiceGrouping;
use App\Enums\InvoiceStatus;
use App\Enums\RevenueEntryStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\RevenueEntry;
use App\Models\RevenueSource;
use App\Models\ServiceProfile;
use App\Nfse\Support\Document;
use App\Nfse\Support\Money;
use App\Sources\SourceManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Transforma receitas pendentes em notas (rascunho), agrupando conforme a
 * configuração da origem: uma nota por transação ou uma por pagador/mês.
 */
class InvoicePlanner
{
    public function __construct(private readonly SourceManager $sources) {}

    /**
     * @param  list<int>|null  $entryIds  seleção manual (ignora a regra de mês fechado)
     * @return Collection<int, Invoice>
     */
    public function plan(Company $company, ?RevenueSource $source = null, ?CarbonImmutable $competence = null, ?array $entryIds = null, ?int $userId = null): Collection
    {
        $profiles = ServiceProfile::withoutGlobalScopes()->where('company_id', $company->id)->get();
        if ($profiles->isEmpty()) {
            throw new RuntimeException('Cadastre ao menos um perfil de serviço antes de gerar notas.');
        }

        $query = RevenueEntry::withoutGlobalScopes()
            ->with('source')
            ->where('company_id', $company->id)
            ->where('status', RevenueEntryStatus::Pending)
            ->whereNull('invoice_id')
            ->orderBy('occurred_at');

        $source && $query->where('revenue_source_id', $source->id);
        $competence && $query->whereDate('competence', $competence->startOfMonth()->toDateString());

        if ($entryIds !== null) {
            $query->whereIn('id', $entryIds);
        } else {
            // Notas mensais só depois que o mês fecha; por transação, a qualquer momento.
            $currentMonth = now()->startOfMonth()->toDateString();
            $query->where(function ($q) use ($currentMonth) {
                $q->whereHas('source', fn ($s) => $s->where('grouping', InvoiceGrouping::PerTransaction))
                    ->orWhereDate('competence', '<', $currentMonth);
            });
        }

        $groups = $query->get()->groupBy(function (RevenueEntry $entry) use ($profiles) {
            $profile = $this->profileFor($profiles, $entry->revenue_type);
            if (! $profile) {
                return 'no-profile';
            }

            $payerKey = Document::normalize($entry->payer_document)
                ?? $entry->payer_external_id
                ?? 'entry:'.$entry->id;

            return $entry->source->grouping === InvoiceGrouping::PerTransaction
                ? "tx|{$entry->id}|{$profile->id}"
                : implode('|', ['m', $entry->revenue_source_id, $entry->competence->format('Y-m'), $payerKey, $profile->id]);
        });

        $groups->forget('no-profile');

        return $groups->map(fn (Collection $entries) => $this->createInvoice(
            $company,
            $entries,
            $this->profileFor($profiles, $entries->first()->revenue_type),
            $userId,
        ))->values();
    }

    /** Perfil específico do tipo tem prioridade sobre o perfil padrão/genérico. */
    /** @param  Collection<int, ServiceProfile>  $profiles */
    public function profileFor(Collection $profiles, string $revenueType): ?ServiceProfile
    {
        return $profiles->first(fn (ServiceProfile $p) => ! empty($p->revenue_types) && in_array($revenueType, $p->revenue_types, true))
            ?? $profiles->first(fn (ServiceProfile $p) => $p->is_default)
            ?? $profiles->first(fn (ServiceProfile $p) => empty($p->revenue_types));
    }

    /** @param  Collection<int, RevenueEntry>  $entries */
    private function createInvoice(Company $company, Collection $entries, ServiceProfile $profile, ?int $userId): Invoice
    {
        return DB::transaction(function () use ($company, $entries, $profile, $userId) {
            $first = $entries->first();
            $amount = (int) $entries->sum('taxable_amount_cents');
            $document = Document::normalize($first->payer_document);
            $types = $this->sources->for($first->source)->revenueTypes();

            $invoice = Invoice::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'revenue_source_id' => $first->revenue_source_id,
                'service_profile_id' => $profile->id,
                'status' => InvoiceStatus::Draft,
                'driver' => $company->nfse_driver,
                'environment' => $company->nfse_environment,
                'competence' => $first->competence,
                'taker_name' => $document ? $first->payer_name : null,
                'taker_document' => $document,
                'taker_email' => $document ? $first->payer_email : null,
                'taker_external_id' => $first->payer_external_id,
                'national_tax_code' => $profile->national_tax_code,
                'municipal_tax_code' => $profile->municipal_tax_code,
                'nbs_code' => $profile->nbs_code,
                'description' => $profile->renderDescription([
                    'payer' => $first->payer_name ?? 'Usuário',
                    'competence' => $first->competence->format('m/Y'),
                    'count' => (string) $entries->count(),
                    'types' => $entries->pluck('revenue_type')->unique()->map(fn ($t) => $types[$t] ?? $t)->implode(', '),
                    'amount' => 'R$ '.number_format($amount / 100, 2, ',', '.'),
                ]),
                'amount_cents' => $amount,
                'iss_rate' => $profile->iss_rate,
                'iss_amount_cents' => Money::percent($amount, $profile->iss_rate),
                'iss_withheld' => $profile->iss_withheld,
                'created_by' => $userId,
            ]);

            RevenueEntry::withoutGlobalScopes()->whereIn('id', $entries->pluck('id'))->update([
                'invoice_id' => $invoice->id,
                'status' => RevenueEntryStatus::Invoiced,
            ]);

            return $invoice;
        });
    }
}
