<?php

namespace App\Models;

use App\Enums\CompanyRole;
use App\Enums\NfseEnvironment;
use App\Enums\TaxRegime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $legal_name
 * @property string|null $trade_name
 * @property string $cnpj
 * @property string|null $municipal_registration
 * @property string|null $state_registration
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $zip_code
 * @property string|null $street
 * @property string|null $number
 * @property string|null $complement
 * @property string|null $district
 * @property string|null $city_name
 * @property string $city_ibge_code
 * @property string $state
 * @property TaxRegime $tax_regime
 * @property string|null $simples_annex
 * @property bool $use_fator_r
 * @property int $special_tax_regime
 * @property int|null $mei_monthly_das_cents
 * @property string $nfse_driver
 * @property NfseEnvironment $nfse_environment
 * @property string $dps_series
 * @property int $next_dps_number
 * @property bool $active
 * @property-read Pivot&object{role: string} $pivot
 */
class Company extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'legal_name', 'trade_name', 'cnpj', 'municipal_registration', 'state_registration',
        'email', 'phone', 'zip_code', 'street', 'number', 'complement', 'district',
        'city_name', 'city_ibge_code', 'state', 'tax_regime', 'simples_annex', 'use_fator_r',
        'special_tax_regime', 'mei_monthly_das_cents', 'nfse_driver', 'nfse_environment',
        'dps_series', 'active',
    ];

    protected function casts(): array
    {
        return [
            'tax_regime' => TaxRegime::class,
            'nfse_environment' => NfseEnvironment::class,
            'use_fator_r' => 'boolean',
            'active' => 'boolean',
            'special_tax_regime' => 'integer',
            'mei_monthly_das_cents' => 'integer',
            'next_dps_number' => 'integer',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<Certificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /** @return HasOne<Certificate, $this> */
    public function activeCertificate(): HasOne
    {
        return $this->hasOne(Certificate::class)->where('is_active', true)->latestOfMany('valid_to');
    }

    /** @return HasMany<ServiceProfile, $this> */
    public function serviceProfiles(): HasMany
    {
        return $this->hasMany(ServiceProfile::class);
    }

    /** @return HasMany<RevenueSource, $this> */
    public function revenueSources(): HasMany
    {
        return $this->hasMany(RevenueSource::class);
    }

    public function roleOf(User $user): ?CompanyRole
    {
        $role = $this->users()->whereKey($user->id)->first()?->pivot?->role;

        return $role ? CompanyRole::from($role) : null;
    }

    /**
     * Reserva o próximo número de DPS de forma atômica (lock pessimista), para
     * que dois workers nunca usem o mesmo número na mesma série.
     */
    public function reserveDpsNumber(): int
    {
        return DB::transaction(function () {
            $locked = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            $number = $locked->next_dps_number;
            $locked->forceFill(['next_dps_number' => $number + 1])->save();
            $this->next_dps_number = $number + 1;

            return $number;
        });
    }

    public function displayName(): string
    {
        return $this->trade_name ?: $this->legal_name;
    }
}
