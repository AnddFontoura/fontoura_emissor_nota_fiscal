<?php

namespace App\Models;

use App\Enums\TaxRegime;
use App\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property CarbonImmutable $competence
 * @property TaxRegime $tax_regime
 * @property string $status
 * @property int $gross_collected_cents
 * @property int $platform_revenue_cents
 * @property int $net_profit_cents
 * @property int $invoiced_revenue_cents
 * @property int $unbilled_revenue_cents
 * @property int $tax_base_cents
 * @property int $invoice_count
 * @property int|null $rbt12_cents
 * @property int|null $rbt12_override_cents
 * @property int|null $payroll12_cents
 * @property string|null $annex
 * @property int|null $bracket
 * @property float|null $nominal_rate
 * @property float|null $effective_rate
 * @property int $tax_amount_cents
 * @property list<array<string, mixed>>|null $breakdown
 * @property list<string>|null $notes
 * @property CarbonImmutable|null $due_date
 * @property CarbonImmutable|null $calculated_at
 * @property CarbonImmutable|null $paid_at
 * @property string|null $payment_reference
 */
class TaxAssessment extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'competence', 'tax_regime', 'status', 'gross_collected_cents',
        'platform_revenue_cents', 'net_profit_cents', 'invoiced_revenue_cents', 'unbilled_revenue_cents', 'tax_base_cents', 'invoice_count',
        'rbt12_cents', 'rbt12_override_cents', 'payroll12_cents', 'annex', 'bracket',
        'nominal_rate', 'effective_rate', 'tax_amount_cents', 'breakdown', 'notes', 'due_date',
        'calculated_at', 'paid_at', 'payment_reference',
    ];

    protected function casts(): array
    {
        return [
            'competence' => 'date:Y-m-d',
            'tax_regime' => TaxRegime::class,
            'breakdown' => 'array',
            'notes' => 'array',
            'due_date' => 'date:Y-m-d',
            'calculated_at' => 'datetime',
            'paid_at' => 'datetime',
            'nominal_rate' => 'float',
            'effective_rate' => 'float',
            'gross_collected_cents' => 'integer',
            'platform_revenue_cents' => 'integer',
            'net_profit_cents' => 'integer',
            'invoiced_revenue_cents' => 'integer',
            'unbilled_revenue_cents' => 'integer',
            'tax_base_cents' => 'integer',
            'tax_amount_cents' => 'integer',
            'rbt12_cents' => 'integer',
            'rbt12_override_cents' => 'integer',
            'payroll12_cents' => 'integer',
        ];
    }
}
