<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\RevenueEntryStatus;
use App\Http\Controllers\Controller;
use App\Models\RevenueEntry;
use App\Models\RevenueSource;
use App\Nfse\Support\Document;
use App\Services\InvoicePlanner;
use App\Sources\SisbrasfuteDatabaseDriver;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class RevenueEntryController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'competence' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'string'],
            'type' => ['nullable', 'string'],
            'source' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = RevenueEntry::query()
            ->when($filters['competence'] ?? null, fn ($q, $c) => $q->whereDate('competence', $c.'-01'))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('revenue_type', $t))
            ->when($filters['source'] ?? null, fn ($q, $s) => $q->where('revenue_source_id', $s))
            ->when($filters['search'] ?? null, function ($q, $term) {
                $digits = Document::digits($term);
                $q->where(fn ($w) => $w->where('payer_name', 'like', "%{$term}%")
                    ->when($digits !== '', fn ($w) => $w->orWhere('payer_document', 'like', "{$digits}%")));
            });

        $totals = (clone $query)->selectRaw('COUNT(*) as count, COALESCE(SUM(gross_amount_cents),0) as gross, COALESCE(SUM(platform_fee_cents),0) as platform, COALESCE(SUM(bank_fee_cents),0) as bank, COALESCE(SUM(net_profit_cents),0) as net, COALESCE(SUM(taxable_amount_cents),0) as taxable')
            ->first();

        return Inertia::render('revenue/Index', [
            'entries' => $query->with('invoice:id,uuid,status,nfse_number')->orderByDesc('occurred_at')->paginate(50)->withQueryString()
                ->through(fn (RevenueEntry $e) => [
                    'id' => $e->id,
                    'external_id' => $e->external_id,
                    'type' => $e->revenue_type,
                    'occurred_at' => $e->occurred_at->format('d/m/Y H:i'),
                    'competence' => $e->competence->format('m/Y'),
                    'payer_name' => $e->payer_name,
                    'payer_document' => $e->payer_document ? Document::format($e->payer_document) : null,
                    'gross' => $e->gross_amount_cents,
                    'platform' => $e->platform_fee_cents,
                    'bank' => $e->bank_fee_cents,
                    'net' => $e->net_profit_cents,
                    'taxable' => $e->taxable_amount_cents,
                    'status' => $e->status->value,
                    'status_label' => $e->status->label(),
                    'status_reason' => $e->status_reason,
                    'invoice' => $e->invoice ? ['uuid' => $e->invoice->uuid, 'number' => $e->invoice->nfse_number, 'status' => $e->invoice->status->label()] : null,
                ]),
            'totals' => $totals,
            'filters' => $filters,
            'sources' => RevenueSource::query()->get(['id', 'name']),
            'types' => SisbrasfuteDatabaseDriver::TYPES,
            'statuses' => collect(RevenueEntryStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    /** Gera notas (rascunho) a partir das receitas pendentes selecionadas ou do filtro. */
    public function generate(Request $request, InvoicePlanner $planner, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('operate-company');
        $data = $request->validate([
            'entry_ids' => ['nullable', 'array'],
            'entry_ids.*' => ['integer'],
            'competence' => ['nullable', 'date_format:Y-m'],
            'source' => ['nullable', 'integer'],
        ]);

        try {
            $invoices = $planner->plan(
                $current->get(),
                isset($data['source']) ? RevenueSource::query()->findOrFail((int) $data['source']) : null,
                isset($data['competence']) ? CarbonImmutable::createFromFormat('Y-m-d', $data['competence'].'-01') : null,
                $data['entry_ids'] ?? null,
                $request->user()->id,
            );
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => $invoices->isEmpty() ? 'info' : 'success',
            'message' => $invoices->isEmpty()
                ? 'Nenhuma receita pendente elegível. Notas mensais só são geradas após o fechamento do mês (ou selecione as receitas manualmente).'
                : "{$invoices->count()} nota(s) gerada(s) como rascunho. Revise e emita.",
        ]);

        return to_route('invoices.index', ['status' => 'draft']);
    }
}
