<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\TaxAssessment;
use App\Services\TaxAssessmentService;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class TaxAssessmentController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('taxes/Index', [
            'assessments' => TaxAssessment::query()->orderByDesc('competence')->get()->map(fn (TaxAssessment $a) => $this->present($a)),
        ]);
    }

    public function show(string $competence, CurrentCompany $current): Response
    {
        $date = $this->parse($competence);
        $assessment = TaxAssessment::query()->whereDate('competence', $date->toDateString())->first();

        $pendingDrafts = Invoice::query()->whereDate('competence', $date->toDateString())
            ->whereIn('status', [InvoiceStatus::Draft, InvoiceStatus::Queued, InvoiceStatus::Processing, InvoiceStatus::Error, InvoiceStatus::Rejected])
            ->count();

        return Inertia::render('taxes/Show', [
            'competence' => $date->format('Y-m'),
            'assessment' => $assessment ? $this->present($assessment) : null,
            'company' => [
                'name' => $current->get()->displayName(),
                'cnpj' => $current->get()->cnpj,
                'tax_regime' => $current->get()->tax_regime->label(),
            ],
            'pendingInvoices' => $pendingDrafts,
        ]);
    }

    public function calculate(Request $request, TaxAssessmentService $service, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('operate-company');
        $data = $request->validate([
            'competence' => ['required', 'date_format:Y-m'],
            'rbt12_override' => ['nullable', 'numeric', 'min:0'],
            'payroll12' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $service->calculate(
                $current->get(),
                $this->parse($data['competence']),
                isset($data['rbt12_override']) ? (int) round($data['rbt12_override'] * 100) : null,
                isset($data['payroll12']) ? (int) round($data['payroll12'] * 100) : null,
            );
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Apuração calculada sobre a receita da plataforma.']);

        return to_route('taxes.show', $data['competence']);
    }

    public function updateStatus(Request $request, TaxAssessment $assessment): RedirectResponse
    {
        Gate::authorize('operate-company');
        $data = $request->validate([
            'status' => ['required', 'in:open,closed,paid'],
            'payment_reference' => ['nullable', 'required_if:status,paid', 'string', 'max:100'],
        ]);

        $assessment->update([
            'status' => $data['status'],
            'paid_at' => $data['status'] === 'paid' ? now() : null,
            'payment_reference' => $data['status'] === 'paid' ? $data['payment_reference'] : $assessment->payment_reference,
        ]);
        AuditLog::record('tax.status_changed', $assessment, $data);

        return back();
    }

    private function parse(string $competence): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $competence.'-01')->startOfMonth();
    }

    private function present(TaxAssessment $a): array
    {
        return [
            ...$a->toArray(),
            'competence_label' => $a->competence->format('m/Y'),
            'competence_key' => $a->competence->format('Y-m'),
            'tax_regime_label' => $a->tax_regime->label(),
            'due_date' => $a->due_date?->format('d/m/Y'),
            'paid_at' => $a->paid_at?->format('d/m/Y'),
            'calculated_at' => $a->calculated_at?->format('d/m/Y H:i'),
        ];
    }
}
