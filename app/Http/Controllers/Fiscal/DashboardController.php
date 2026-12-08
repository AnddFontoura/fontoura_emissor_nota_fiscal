<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\InvoiceStatus;
use App\Enums\RevenueEntryStatus;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Invoice;
use App\Models\RevenueEntry;
use App\Models\RevenueSource;
use App\Models\ServiceProfile;
use App\Models\TaxAssessment;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(CurrentCompany $current): Response
    {
        $start = now()->subMonths(5)->startOfMonth();

        $months = RevenueEntry::query()
            ->where('competence', '>=', $start->toDateString())
            ->where('status', '!=', RevenueEntryStatus::Refunded)
            ->selectRaw('competence, SUM(gross_amount_cents) as gross, SUM(platform_fee_cents) as platform, SUM(net_profit_cents) as net')
            ->groupBy('competence')->orderBy('competence')->toBase()->get()
            ->map(fn (object $r) => [
                'competence' => CarbonImmutable::parse($r->competence)->format('m/Y'),
                'gross' => (int) $r->gross,
                'platform' => (int) $r->platform,
                'net' => (int) $r->net,
            ]);

        $certificate = Certificate::query()->where('is_active', true)->orderByDesc('valid_to')->first();

        $invoiceCounts = Invoice::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Dashboard', [
            'months' => $months,
            'pending' => [
                'entries' => RevenueEntry::query()->where('status', RevenueEntryStatus::Pending)->count(),
                'amount' => (int) RevenueEntry::query()->where('status', RevenueEntryStatus::Pending)->sum('taxable_amount_cents'),
            ],
            'invoices' => [
                'authorized' => (int) ($invoiceCounts[InvoiceStatus::Authorized->value] ?? 0),
                'draft' => (int) ($invoiceCounts[InvoiceStatus::Draft->value] ?? 0),
                'in_progress' => (int) (($invoiceCounts[InvoiceStatus::Queued->value] ?? 0) + ($invoiceCounts[InvoiceStatus::Processing->value] ?? 0)),
                'failed' => (int) (($invoiceCounts[InvoiceStatus::Error->value] ?? 0) + ($invoiceCounts[InvoiceStatus::Rejected->value] ?? 0)),
                'needs_cancellation' => Invoice::query()->where('needs_cancellation', true)->count(),
            ],
            'lastAssessment' => TaxAssessment::query()->orderByDesc('competence')->first()?->only(['competence', 'tax_amount_cents', 'tax_base_cents', 'status', 'effective_rate']),
            'setup' => [
                'certificate' => $certificate ? [
                    'subject' => $certificate->subject_name,
                    'valid_to' => $certificate->valid_to->format('d/m/Y'),
                    'days' => $certificate->daysToExpire(),
                ] : null,
                'has_profile' => ServiceProfile::query()->exists(),
                'has_source' => RevenueSource::query()->exists(),
                'environment' => $current->get()->nfse_environment->label(),
                'driver' => $current->get()->nfse_driver,
            ],
        ]);
    }
}
