<?php

namespace App\Models;

use App\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $pfx base64 do PKCS#12 (criptografado em repouso)
 * @property string $password senha do PKCS#12 (criptografada em repouso)
 */
/**
 * @property int $id
 * @property int $company_id
 * @property string|null $alias
 * @property string $pfx base64 do PKCS#12 (criptografado em repouso)
 * @property string $password senha do PKCS#12 (criptografada em repouso)
 * @property string $subject_name
 * @property string|null $issuer_name
 * @property string|null $document
 * @property string|null $serial_number
 * @property string $thumbprint
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable $valid_to
 * @property bool $is_active
 * @property int|null $uploaded_by
 */
class Certificate extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'alias', 'pfx', 'password', 'subject_name', 'issuer_name', 'document',
        'serial_number', 'thumbprint', 'valid_from', 'valid_to', 'is_active', 'uploaded_by',
    ];

    protected $hidden = ['pfx', 'password'];

    protected function casts(): array
    {
        return [
            'pfx' => 'encrypted',
            'password' => 'encrypted',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function isExpired(): bool
    {
        return $this->valid_to->isPast();
    }

    public function daysToExpire(): int
    {
        return (int) floor(now()->diffInDays($this->valid_to, false));
    }

    public function pfxBinary(): string
    {
        return base64_decode($this->pfx, true) ?: '';
    }
}
