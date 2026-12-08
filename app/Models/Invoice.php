<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\NfseEnvironment;
use App\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $uuid
 * @property int $company_id
 * @property int|null $revenue_source_id
 * @property int|null $service_profile_id
 * @property int|null $certificate_id
 * @property InvoiceStatus $status
 * @property string $driver
 * @property NfseEnvironment $environment
 * @property CarbonImmutable $competence
 * @property string|null $dps_series
 * @property int|null $dps_number
 * @property string|null $dps_id
 * @property string|null $taker_name
 * @property string|null $taker_document
 * @property string|null $taker_email
 * @property string|null $taker_external_id
 * @property string $national_tax_code
 * @property string|null $municipal_tax_code
 * @property string|null $nbs_code
 * @property string $description
 * @property int $amount_cents
 * @property string $iss_rate
 * @property int $iss_amount_cents
 * @property bool $iss_withheld
 * @property string|null $access_key
 * @property string|null $nfse_number
 * @property CarbonImmutable|null $issued_at
 * @property string|null $dps_xml_path
 * @property string|null $nfse_xml_path
 * @property list<array{code: string|null, message: string}>|null $messages
 * @property int $attempts
 * @property CarbonImmutable|null $last_attempt_at
 * @property bool $needs_cancellation
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property-read int|null $entries_count
 */
class Invoice extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = [
        'company_id', 'revenue_source_id', 'service_profile_id', 'certificate_id', 'status',
        'driver', 'environment', 'competence', 'dps_series', 'dps_number', 'dps_id',
        'taker_name', 'taker_document', 'taker_email', 'taker_external_id',
        'national_tax_code', 'municipal_tax_code', 'nbs_code', 'description', 'amount_cents',
        'iss_rate', 'iss_amount_cents', 'iss_withheld', 'access_key', 'nfse_number', 'issued_at',
        'dps_xml_path', 'nfse_xml_path', 'messages', 'attempts', 'last_attempt_at',
        'needs_cancellation', 'cancelled_at', 'cancel_reason', 'created_by',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'environment' => NfseEnvironment::class,
            'competence' => 'date:Y-m-d',
            'amount_cents' => 'integer',
            'iss_amount_cents' => 'integer',
            'iss_rate' => 'decimal:2',
            'iss_withheld' => 'boolean',
            'messages' => 'array',
            'issued_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'needs_cancellation' => 'boolean',
            'dps_number' => 'integer',
        ];
    }

    /** @return HasMany<RevenueEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(RevenueEntry::class);
    }

    /** @return HasMany<InvoiceEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(InvoiceEvent::class)->latest('id');
    }

    /** @return BelongsTo<ServiceProfile, $this> */
    public function serviceProfile(): BelongsTo
    {
        return $this->belongsTo(ServiceProfile::class);
    }

    /** @return BelongsTo<Certificate, $this> */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    /** @return BelongsTo<RevenueSource, $this> */
    public function revenueSource(): BelongsTo
    {
        return $this->belongsTo(RevenueSource::class);
    }

    public function log(string $type, bool $success, ?string $message = null, ?array $payload = null, ?int $httpStatus = null): InvoiceEvent
    {
        return $this->events()->create([
            'type' => $type,
            'success' => $success,
            'message' => $message ? mb_substr($message, 0, 2000) : null,
            'payload' => $payload,
            'http_status' => $httpStatus,
            'user_id' => auth()->id(),
        ]);
    }
}
