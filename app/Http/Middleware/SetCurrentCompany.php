<?php

namespace App\Http\Middleware;

use App\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define a empresa corrente a partir do usuário logado. Roda ANTES do
 * SubstituteBindings (ver bootstrap/app.php) para que o route model binding já
 * aplique o filtro por empresa — um ID de outra empresa resulta em 404.
 */
class SetCurrentCompany
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $company = $user->current_company_id
                ? $user->companies()->whereKey($user->current_company_id)->where('active', true)->first()
                : null;

            $company ??= $user->companies()->where('active', true)->orderBy('legal_name')->first();

            if ($company && $company->id !== $user->current_company_id) {
                $user->forceFill(['current_company_id' => $company->id])->save();
            }

            $this->current->set($company);
        }

        return $next($request);
    }
}
