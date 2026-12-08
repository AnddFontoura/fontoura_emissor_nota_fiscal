<?php

namespace App\Models;

use App\Enums\RevenueEntryStatus;
use App\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $revenue_source_id
 * @property string $external_id
 * @property string|null $external_transaction_id
 * @property string $revenue_type
 * @property string|null $description
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $competence
 * @property string|null $payer_external_id
 * @property string|null $payer_name
 * @property string|null $payer_document
 * @property string|null $payer_email
 * @property int $gross_amount_cents
 * @property int $platform_fee_cents
 * @property int $bank_fee_cents
 * @property int $net_profit_cents
 * @property int $taxable_amount_cents
 * @property RevenueEntryStatus $status
 * @property string|null $status_reason
 * @property string|null $source_status
 * @property int|null $invoice_id
 * @property array<string, mixed>|null $raw
 * @property-read RevenueSource $source
 * @property-read Invoice|null $invoice
 */
class RevenueEntry extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'revenue_source_id', 'external_id', 'external_transaction_id', 'revenue_type',
        'description', 'occurred_at', 'competence', 'payer_external_id', 'payer_name',
        'payer_document', 'payer_email', 'gross_amount_cents', 'platform_fee_cents',
        'bank_fee_cents', 'net_profit_cents', 'taxable_amount_cents', 'status', 'status_reason',
        'source_status', 'invoice_id', 'raw',
    ];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'competence' => 'date:Y-m-d',
            'status' => RevenueEntryStatus::class,
            'raw' => 'array',
            'gross_amount_cents' => 'integer',
            'platform_fee_cents' => 'integer',
            'bank_fee_cents' => 'integer',
            'net_profit_cents' => 'integer',
            'taxable_amount_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<RevenueSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(RevenueSource::class, 'revenue_source_id');
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
