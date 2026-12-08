<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\RevenueEntryStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\RevenueEntry;
use App\Models\TaxAssessment;
use App\Tax\TaxCalculator;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Apuração mensal. A base de cálculo é a receita PRÓPRIA da plataforma:
 *  - NFS-e autorizadas da competência, mais
 *  - receitas próprias ainda sem nota (pagador sem CPF, mês não faturado...),
 *    porque a receita bruta existe independentemente da emissão da nota.
 * O total movimentado (que inclui o dinheiro dos times) aparece só para
 * conferência e NUNCA entra na base.
 */
class TaxAssessmentService
{
    public function __construct(private readonly TaxCalculator $calculator) {}

    public function calculate(Company $company, CarbonImmutable $competence, ?int $rbt12Override = null, ?int $payroll12 = null): TaxAssessment
    {
        $competence = $competence->startOfMonth();

        $assessment = TaxAssessment::withoutGlobalScopes()->firstOrNew([
            'company_id' => $company->id,
            'competence' => $competence->toDateString(),
        ]);

        if ($assessment->exists && $assessment->status !== 'open') {
            throw new RuntimeException('Apuração fechada. Reabra para recalcular.');
        }

        $rbt12Override ??= $assessment->rbt12_override_cents;
        $payroll12 ??= $assessment->payroll12_cents;

        $invoices = Invoice::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('status', InvoiceStatus::Authorized)
            ->whereDate('competence', $competence->toDateString());

        $invoiced = (int) (clone $invoices)->sum('amount_cents');
        $iss = (int) (clone $invoices)->where('iss_withheld', false)->sum('iss_amount_cents');

        $entries = RevenueEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereDate('competence', $competence->toDateString())
            ->where('status', '!=', RevenueEntryStatus::Refunded);

        // Receita própria sem nota autorizada (pendente, ignorada, ou em nota
        // ainda não autorizada). Receitas com valor <= 0 não somam.
        $unbilled = (int) (clone $entries)
            ->where('taxable_amount_cents', '>', 0)
            ->where(fn ($q) => $q->whereNull('invoice_id')
                ->orWhereHas('invoice', fn ($i) => $i->withoutGlobalScopes()->where('status', '!=', InvoiceStatus::Authorized)))
            ->sum('taxable_amount_cents');

        $base = $invoiced + $unbilled;

        // RBT12: receita própria (com ou sem nota) dos 12 meses anteriores
        $rbt12 = $rbt12Override ?? (int) RevenueEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('status', '!=', RevenueEntryStatus::Refunded)
            ->where('taxable_amount_cents', '>', 0)
            ->whereDate('competence', '>=', $competence->subMonths(12)->toDateString())
            ->whereDate('competence', '<', $competence->toDateString())
            ->sum('taxable_amount_cents');

        $calc = $this->calculator->calculate($company, $competence, $base, $iss, $rbt12, $payroll12);
        $notes = $calc->notes;
        if ($unbilled > 0) {
            array_unshift($notes, sprintf(
                'Inclui R$ %s de receita própria sem NFS-e autorizada (pagadores sem CPF ou notas ainda não emitidas): a receita bruta independe da emissão da nota.',
                number_format($unbilled / 100, 2, ',', '.'),
            ));
        }

        $assessment->fill([
            'tax_regime' => $company->tax_regime,
            'status' => 'open',
            'gross_collected_cents' => (int) (clone $entries)->sum('gross_amount_cents'),
            'platform_revenue_cents' => (int) (clone $entries)->sum('platform_fee_cents'),
            'net_profit_cents' => (int) (clone $entries)->sum('net_profit_cents'),
            'invoiced_revenue_cents' => $invoiced,
            'unbilled_revenue_cents' => $unbilled,
            'tax_base_cents' => $base,
            'invoice_count' => (clone $invoices)->count(),
            'rbt12_cents' => $calc->rbt12Cents ?? $rbt12,
            'rbt12_override_cents' => $rbt12Override,
            'payroll12_cents' => $payroll12,
            'annex' => $calc->annex,
            'bracket' => $calc->bracket,
            'nominal_rate' => $calc->nominalRate,
            'effective_rate' => $calc->effectiveRate,
            'tax_amount_cents' => $calc->totalCents,
            'breakdown' => $calc->breakdown,
            'notes' => $notes,
            'due_date' => $calc->dueDate,
            'calculated_at' => now(),
        ])->save();

        return $assessment;
    }
}
