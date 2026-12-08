<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\CompanyRole;
use App\Enums\NfseEnvironment;
use App\Enums\TaxRegime;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Nfse\NfseManager;
use App\Nfse\Support\Document;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('companies/Index', [
            'companies' => $request->user()->companies()->orderBy('legal_name')->get()
                ->map(fn (Company $c) => [
                    'id' => $c->id,
                    'name' => $c->displayName(),
                    'legal_name' => $c->legal_name,
                    'cnpj' => Document::format($c->cnpj),
                    'tax_regime' => $c->tax_regime->label(),
                    'environment' => $c->nfse_environment->label(),
                    'driver' => $c->nfse_driver,
                    'role' => CompanyRole::from($c->pivot->role)->label(),
                    'active' => $c->active,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('companies/Form', ['company' => null, ...$this->options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $company = Company::create($data);
        $company->users()->attach($request->user()->id, ['role' => CompanyRole::Owner->value]);
        $request->user()->forceFill(['current_company_id' => $company->id])->save();

        app(CurrentCompany::class)->set($company);
        AuditLog::record('company.created', $company);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empresa cadastrada. Agora envie o certificado digital.']);

        return to_route('certificates.index');
    }

    public function edit(CurrentCompany $current): Response
    {
        Gate::authorize('manage-company');

        return Inertia::render('companies/Form', ['company' => $current->get(), ...$this->options()]);
    }

    public function update(Request $request, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('manage-company');
        $company = $current->get();

        $data = $this->validated($request, $company);
        if ($request->filled('next_dps_number')) {
            // Só permite avançar a numeração (nunca reutilizar números já usados).
            $next = (int) $request->input('next_dps_number');
            if ($next > $company->next_dps_number) {
                $company->next_dps_number = $next;
            }
        }

        $company->fill($data)->save();
        AuditLog::record('company.updated', $company, ['changes' => array_keys($company->getChanges())]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dados da empresa atualizados.']);

        return back();
    }

    public function switch(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()->belongsToCompany($company), 403);

        $request->user()->forceFill(['current_company_id' => $company->id])->save();

        return to_route('dashboard');
    }

    private function validated(Request $request, ?Company $company = null): array
    {
        $request->merge([
            'cnpj' => Document::digits($request->input('cnpj')),
            'zip_code' => Document::digits($request->input('zip_code')) ?: null,
        ]);

        return $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'cnpj' => ['required', 'digits:14', Rule::unique('companies', 'cnpj')->ignore($company?->id),
                fn ($attr, $value, $fail) => Document::isCnpj($value) || $fail('CNPJ inválido.')],
            'municipal_registration' => ['nullable', 'string', 'max:20'],
            'state_registration' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'zip_code' => ['nullable', 'digits:8'],
            'street' => ['nullable', 'string', 'max:255'],
            'number' => ['nullable', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'city_name' => ['nullable', 'string', 'max:255'],
            'city_ibge_code' => ['required', 'digits:7'],
            'state' => ['required', 'string', 'size:2'],
            'tax_regime' => ['required', Rule::enum(TaxRegime::class)],
            'simples_annex' => ['nullable', 'in:III,V'],
            'use_fator_r' => ['boolean'],
            'special_tax_regime' => ['required', 'integer', 'between:0,9'],
            'mei_monthly_das_cents' => ['nullable', 'integer', 'min:0'],
            'nfse_driver' => ['required', Rule::in(array_keys(NfseManager::DRIVERS))],
            'nfse_environment' => ['required', Rule::enum(NfseEnvironment::class)],
            'dps_series' => ['required', 'regex:/^\d{1,5}$/'],
        ]);
    }

    private function options(): array
    {
        return [
            'taxRegimes' => collect(TaxRegime::cases())->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()]),
            'environments' => collect(NfseEnvironment::cases())->map(fn ($e) => ['value' => $e->value, 'label' => $e->label()]),
            'drivers' => collect(NfseManager::DRIVERS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'specialRegimes' => [
                ['value' => 0, 'label' => 'Nenhum'],
                ['value' => 1, 'label' => 'Ato cooperado'],
                ['value' => 2, 'label' => 'Estimativa'],
                ['value' => 3, 'label' => 'Microempresa municipal'],
                ['value' => 4, 'label' => 'Notário ou registrador'],
                ['value' => 5, 'label' => 'Profissional autônomo'],
                ['value' => 6, 'label' => 'Sociedade de profissionais'],
            ],
        ];
    }
}
