<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Jobs\IssueInvoiceJob;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Nfse\Support\Document;
use App\Services\InvoiceIssuer;
use App\Services\InvoiceXmlExporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InvoiceController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'competence' => ['nullable', 'date_format:Y-m'],
            'search' => ['nullable', 'string', 'max:100'],
            'needs_cancellation' => ['nullable', 'boolean'],
        ]);

        $query = Invoice::query()
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['competence'] ?? null, fn ($q, $c) => $q->whereDate('competence', $c.'-01'))
            ->when($filters['needs_cancellation'] ?? null, fn ($q) => $q->where('needs_cancellation', true))
            ->when($filters['search'] ?? null, function ($q, $term) {
                $digits = Document::digits($term);
                $q->where(fn ($w) => $w->where('taker_name', 'like', "%{$term}%")
                    ->orWhere('nfse_number', $term)
                    ->when($digits !== '', fn ($w) => $w->orWhere('taker_document', 'like', "{$digits}%")));
            });

        $counts = Invoice::query()->selectRaw('status, COUNT(*) as total, SUM(amount_cents) as amount')->groupBy('status')->toBase()->get()
            ->mapWithKeys(fn (object $r) => [(string) $r->status => ['count' => (int) $r->total, 'amount' => (int) $r->amount]]);

        return Inertia::render('invoices/Index', [
            'invoices' => $query->withCount('entries')->orderByDesc('id')->paginate(30)->withQueryString()
                ->through(fn (Invoice $i) => $this->summary($i)),
            'counts' => $counts,
            'filters' => $filters,
            'statuses' => collect(InvoiceStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    public function show(Invoice $invoice): Response
    {
        $invoice->load(['entries', 'events.user:id,name', 'serviceProfile:id,name', 'certificate:id,subject_name,valid_to']);

        return Inertia::render('invoices/Show', [
            'invoice' => [
                ...$this->summary($invoice),
                'dps_id' => $invoice->dps_id,
                'dps_series' => $invoice->dps_series,
                'dps_number' => $invoice->dps_number,
                'driver' => $invoice->driver,
                'environment' => $invoice->environment->label(),
                'national_tax_code' => $invoice->national_tax_code,
                'municipal_tax_code' => $invoice->municipal_tax_code,
                'nbs_code' => $invoice->nbs_code,
                'description' => $invoice->description,
                'iss_rate' => $invoice->iss_rate,
                'iss_amount' => $invoice->iss_amount_cents,
                'iss_withheld' => $invoice->iss_withheld,
                'taker_email' => $invoice->taker_email,
                'messages' => $invoice->messages ?? [],
                'attempts' => $invoice->attempts,
                'cancel_reason' => $invoice->cancel_reason,
                'cancelled_at' => $invoice->cancelled_at?->format('d/m/Y H:i'),
                'service_profile' => $invoice->serviceProfile?->name,
                'certificate' => $invoice->certificate?->subject_name,
                'has_dps_xml' => (bool) $invoice->dps_xml_path,
                'has_nfse_xml' => (bool) $invoice->nfse_xml_path,
                'can_retry' => $invoice->status->canRetry(),
                'can_cancel' => $invoice->status === InvoiceStatus::Authorized,
                'can_discard' => in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Rejected, InvoiceStatus::Error], true),
            ],
            'entries' => $invoice->entries->map(fn ($e) => [
                'id' => $e->id,
                'external_id' => $e->external_id,
                'type' => $e->revenue_type,
                'occurred_at' => $e->occurred_at->format('d/m/Y H:i'),
                'platform' => $e->platform_fee_cents,
                'bank' => $e->bank_fee_cents,
                'net' => $e->net_profit_cents,
                'taxable' => $e->taxable_amount_cents,
                'status' => $e->status->label(),
            ]),
            'events' => $invoice->events->map(fn ($ev) => [
                'id' => $ev->id,
                'type' => $ev->type,
                'success' => $ev->success,
                'message' => $ev->message,
                'http_status' => $ev->http_status,
                'user' => $ev->user?->name,
                'created_at' => $ev->created_at?->format('d/m/Y H:i:s'),
            ]),
        ]);
    }

    /** Enfileira a emissão de uma nota. */
    public function issue(Invoice $invoice): RedirectResponse
    {
        Gate::authorize('operate-company');
        abort_unless($invoice->status->canRetry(), 422, 'Esta nota não pode ser enviada no estado atual.');

        $invoice->update(['status' => InvoiceStatus::Queued]);
        IssueInvoiceJob::dispatch($invoice->id);
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Nota enviada para a fila de emissão.']);

        return back();
    }

    /**
     * Enfileira todas as notas em rascunho (opcionalmente de uma competência).
     * Com failed=1, reenvia as rejeitadas e com erro (a DPS reaproveita o número reservado).
     */
    public function issueAll(Request $request): RedirectResponse
    {
        Gate::authorize('operate-company');
        $data = $request->validate([
            'competence' => ['nullable', 'date_format:Y-m'],
            'failed' => ['nullable', 'boolean'],
        ]);
        $competence = $data['competence'] ?? null;
        $statuses = ($data['failed'] ?? false)
            ? [InvoiceStatus::Rejected, InvoiceStatus::Error]
            : [InvoiceStatus::Draft];

        $ids = Invoice::query()->whereIn('status', $statuses)
            ->when($competence, fn ($q) => $q->whereDate('competence', $competence.'-01'))
            ->pluck('id');

        Invoice::query()->whereIn('id', $ids)->update(['status' => InvoiceStatus::Queued]);
        $ids->each(fn ($id) => IssueInvoiceJob::dispatch($id));

        Inertia::flash('toast', ['type' => 'info', 'message' => "{$ids->count()} nota(s) enviada(s) para a fila de emissão."]);

        return back();
    }

    public function cancel(Request $request, Invoice $invoice, InvoiceIssuer $issuer): RedirectResponse
    {
        Gate::authorize('operate-company');
        $data = $request->validate([
            'reason_code' => ['required', 'in:1,2,9'],
            'reason' => ['required', 'string', 'min:15', 'max:255'],
        ]);

        try {
            $result = $issuer->cancel($invoice, (int) $data['reason_code'], $data['reason']);
        } catch (Throwable $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        AuditLog::record('invoice.cancel_requested', $invoice, ['success' => $result->success]);
        Inertia::flash('toast', $result->success
            ? ['type' => 'success', 'message' => 'NFS-e cancelada. As receitas voltaram para pendentes.']
            : ['type' => 'error', 'message' => 'Cancelamento recusado: '.$result->summary()]);

        return back();
    }

    public function destroy(Invoice $invoice, InvoiceIssuer $issuer): RedirectResponse
    {
        Gate::authorize('operate-company');

        try {
            $issuer->discard($invoice);
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        AuditLog::record('invoice.discarded', null, ['uuid' => $invoice->uuid]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nota descartada; receitas devolvidas para pendentes.']);

        return to_route('invoices.index');
    }

    /** ZIP com os XMLs das NFS-e autorizadas/canceladas da competência + resumo.csv (para a contabilidade). */
    public function xmlExport(string $competence, InvoiceXmlExporter $exporter): BinaryFileResponse|RedirectResponse
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $competence);
        abort_if($month === null, 404);

        try {
            $path = $exporter->export($month);
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        AuditLog::record('invoice.xml_exported', null, ['competence' => $competence]);

        return response()->download($path, $exporter->fileName($month), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    public function xml(Invoice $invoice, string $kind): StreamedResponse
    {
        $path = match ($kind) {
            'dps' => $invoice->dps_xml_path,
            'nfse' => $invoice->nfse_xml_path,
            default => null,
        };
        abort_unless($path && Storage::disk(config('nfse.disk'))->exists($path), 404);

        $name = $kind === 'nfse' ? 'NFSe-'.($invoice->access_key ?? $invoice->uuid) : 'DPS-'.$invoice->dps_id;

        return Storage::disk(config('nfse.disk'))->download($path, $name.'.xml', ['Content-Type' => 'application/xml']);
    }

    public function danfse(Invoice $invoice, InvoiceIssuer $issuer): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($invoice->status === InvoiceStatus::Authorized || $invoice->status === InvoiceStatus::Cancelled, 404);

        $pdf = rescue(fn () => $issuer->danfse($invoice), null, report: false);
        if (! $pdf) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'DANFSe indisponível para esta nota (driver de simulação ou ADN fora do ar).']);

            return back();
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="DANFSe-'.$invoice->access_key.'.pdf"',
        ]);
    }

    private function summary(Invoice $i): array
    {
        return [
            'id' => $i->id,
            'uuid' => $i->uuid,
            'status' => $i->status->value,
            'status_label' => $i->status->label(),
            'competence' => $i->competence->format('m/Y'),
            'taker_name' => $i->taker_name ?? 'Tomador não identificado',
            'taker_document' => $i->taker_document ? Document::format($i->taker_document) : null,
            'amount' => $i->amount_cents,
            'nfse_number' => $i->nfse_number,
            'access_key' => $i->access_key,
            'issued_at' => $i->issued_at?->format('d/m/Y H:i'),
            'entries_count' => $i->entries_count ?? $i->entries()->count(),
            'needs_cancellation' => $i->needs_cancellation,
            'last_message' => collect($i->messages ?? [])->pluck('message')->first(),
        ];
    }
}
