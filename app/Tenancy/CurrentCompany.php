<?php

namespace App\Tenancy;

use App\Models\Company;
use Closure;

/**
 * Empresa "corrente" do contexto (request web, job ou comando). É singleton no
 * container: o middleware SetCurrentCompany a preenche na web e os jobs usam
 * runAs() para executar dentro do contexto de uma empresa específica.
 */
class CurrentCompany
{
    private ?Company $company = null;

    public function set(?Company $company): void
    {
        $this->company = $company;
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    /**
     * Executa o callback no contexto da empresa e restaura o anterior.
     *
     * @template T
     *
     * @param  Closure(Company): T  $callback
     * @return T
     */
    public function runAs(Company $company, Closure $callback): mixed
    {
        $previous = $this->company;
        $this->company = $company;

        try {
            return $callback($company);
        } finally {
            $this->company = $previous;
        }
    }
}
