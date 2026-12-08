<?php

namespace App\Models;

use App\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $national_tax_code
 * @property string|null $municipal_tax_code
 * @property string|null $nbs_code
 * @property string $description_template
 * @property string $iss_rate
 * @property bool $iss_withheld
 * @property list<string>|null $revenue_types
 * @property bool $is_default
 */
class ServiceProfile extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'name', 'national_tax_code', 'municipal_tax_code', 'nbs_code',
        'description_template', 'iss_rate', 'iss_withheld', 'revenue_types', 'is_default',
    ];

    protected function casts(): array
    {
        return [
            'iss_rate' => 'decimal:2',
            'iss_withheld' => 'boolean',
            'revenue_types' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function handles(string $revenueType): bool
    {
        return empty($this->revenue_types) || in_array($revenueType, $this->revenue_types, true);
    }

    /** @param  array<string, string>  $vars */
    public function renderDescription(array $vars): string
    {
        $text = $this->description_template;

        foreach ($vars as $key => $value) {
            $text = str_replace('{'.$key.'}', $value, $text);
        }

        return mb_substr(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 0, 2000);
    }
}
