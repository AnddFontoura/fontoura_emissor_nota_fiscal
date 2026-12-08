<?php

namespace App\Models;

use App\Enums\InvoiceGrouping;
use App\Enums\MissingDocumentPolicy;
use App\Enums\ValueBasis;
use App\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $driver
 * @property array<string, mixed>|null $connection
 * @property list<string>|null $revenue_types
 * @property ValueBasis $value_basis
 * @property InvoiceGrouping $grouping
 * @property MissingDocumentPolicy $missing_document_policy
 * @property CarbonImmutable|null $import_from
 * @property bool $auto_import
 * @property bool $auto_issue
 * @property int $issue_day
 * @property int $cursor
 * @property CarbonImmutable|null $last_synced_at
 * @property string|null $last_error
 * @property bool $active
 * @property-read int $entries_count
 * @property-read int $pending_count
 */
class RevenueSource extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'name', 'driver', 'connection', 'revenue_types', 'value_basis', 'grouping',
        'missing_document_policy', 'import_from', 'auto_import', 'auto_issue', 'issue_day', 'active',
    ];

    protected $hidden = ['connection'];

    protected function casts(): array
    {
        return [
            'connection' => 'encrypted:array',
            'revenue_types' => 'array',
            'value_basis' => ValueBasis::class,
            'grouping' => InvoiceGrouping::class,
            'missing_document_policy' => MissingDocumentPolicy::class,
            'import_from' => 'date',
            'auto_import' => 'boolean',
            'auto_issue' => 'boolean',
            'active' => 'boolean',
            'issue_day' => 'integer',
            'cursor' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return HasMany<RevenueEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(RevenueEntry::class);
    }

    /** Dados de conexão sem a senha, para exibir na tela. */
    public function safeConnection(): array
    {
        $conn = $this->connection ?? [];
        unset($conn['password']);

        return $conn;
    }
}
