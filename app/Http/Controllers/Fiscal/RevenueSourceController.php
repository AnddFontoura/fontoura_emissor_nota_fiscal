<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\InvoiceGrouping;
use App\Enums\MissingDocumentPolicy;
use App\Enums\ValueBasis;
use App\Http\Controllers\Controller;
use App\Jobs\SyncRevenueSourceJob;
use App\Models\AuditLog;
use App\Models\RevenueSource;
use App\Sources\SisbrasfuteDatabaseDriver;
use App\Sources\SourceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RevenueSourceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('sources/Index', [
            'sources' => RevenueSource::query()->withCount([
                'entries as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'entries',
            ])->orderBy('name')->get()->map(fn (RevenueSource $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'driver' => SourceManager::DRIVERS[$s->driver] ?? $s->driver,
                'database' => ($s->connection['host'] ?? '').'/'.($s->connection['database'] ?? ''),
                'value_basis' => $s->value_basis->label(),
                'grouping' => $s->grouping->label(),
                'auto_import' => $s->auto_import,
                'auto_issue' => $s->auto_issue,
                'active' => $s->active,
                'last_synced_at' => $s->last_synced_at?->format('d/m/Y H:i'),
                'last_error' => $s->last_error,
                'entries_count' => $s->entries_count,
                'pending_count' => $s->pending_count,
            ]),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('manage-company');

        return Inertia::render('sources/Form', ['source' => null, ...$this->options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-company');
        $source = new RevenueSource;
        $this->save($source, $request);
        AuditLog::record('source.created', $source);

        return to_route('sources.index');
    }

    public function edit(RevenueSource $source): Response
    {
        Gate::authorize('manage-company');

        return Inertia::render('sources/Form', [
            'source' => [...$source->toArray(), 'connection' => $source->safeConnection(), 'import_from' => $source->import_from?->toDateString()],
            ...$this->options(),
        ]);
    }

    public function update(Request $request, RevenueSource $source): RedirectResponse
    {
        Gate::authorize('manage-company');
        $this->save($source, $request);
        AuditLog::record('source.updated', $source);

        return to_route('sources.index');
    }

    public function destroy(RevenueSource $source): RedirectResponse
    {
        Gate::authorize('manage-company');
        if ($source->entries()->whereNotNull('invoice_id')->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Origem com notas emitidas não pode ser excluída. Desative-a.']);

            return back();
        }
        $source->delete();

        return to_route('sources.index');
    }

    public function test(RevenueSource $source, SourceManager $sources): RedirectResponse
    {
        Gate::authorize('manage-company');
        try {
            $message = $sources->for($source)->test($source);
            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        } catch (Throwable $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Falha na conexão: '.$e->getMessage()]);
        }

        return back();
    }

    public function sync(RevenueSource $source): RedirectResponse
    {
        Gate::authorize('operate-company');
        SyncRevenueSourceJob::dispatch($source->id);
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Importação enfileirada. Atualize a página em instantes.']);

        return back();
    }

    private function save(RevenueSource $source, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'driver' => ['required', Rule::in(array_keys(SourceManager::DRIVERS))],
            'connection.host' => ['required', 'string', 'max:255'],
            'connection.port' => ['required', 'integer', 'between:1,65535'],
            'connection.database' => ['required', 'string', 'max:255'],
            'connection.username' => ['required', 'string', 'max:255'],
            'connection.password' => [$source->exists ? 'nullable' : 'required', 'nullable', 'string', 'max:255'],
            'revenue_types' => ['nullable', 'array'],
            'revenue_types.*' => ['string', Rule::in(array_keys(SisbrasfuteDatabaseDriver::TYPES))],
            'value_basis' => ['required', Rule::enum(ValueBasis::class)],
            'grouping' => ['required', Rule::enum(InvoiceGrouping::class)],
            'missing_document_policy' => ['required', Rule::enum(MissingDocumentPolicy::class)],
            'import_from' => ['nullable', 'date'],
            'auto_import' => ['boolean'],
            'auto_issue' => ['boolean'],
            'issue_day' => ['required', 'integer', 'between:1,28'],
            'active' => ['boolean'],
        ]);

        $connection = ['driver' => 'mysql', ...$data['connection']];
        // Senha em branco na edição = manter a atual
        if (empty($connection['password'])) {
            $connection['password'] = $source->connection['password'] ?? '';
        }
        $data['connection'] = $connection;
        $data['revenue_types'] = ($data['revenue_types'] ?? []) ?: null;

        $source->fill($data)->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Origem salva. Use "Testar conexão" para validar.']);
    }

    private function options(): array
    {
        return [
            'drivers' => collect(SourceManager::DRIVERS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'revenueTypes' => SisbrasfuteDatabaseDriver::TYPES,
            'valueBases' => collect(ValueBasis::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
            'groupings' => collect(InvoiceGrouping::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
            'documentPolicies' => collect(MissingDocumentPolicy::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
        ];
    }
}
