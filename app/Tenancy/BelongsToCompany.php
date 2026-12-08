<?php

namespace App\Tenancy;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isola os registros por empresa: com uma empresa corrente definida, toda
 * consulta é filtrada por company_id e todo registro novo recebe o company_id.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $current = app(CurrentCompany::class);

            if ($current->has()) {
                $builder->where($builder->getModel()->qualifyColumn('company_id'), $current->id());
            }
        });

        static::creating(function ($model) {
            $current = app(CurrentCompany::class);

            if (! $model->company_id && $current->has()) {
                $model->company_id = $current->id();
            }
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
