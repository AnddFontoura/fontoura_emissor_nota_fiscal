<?php

namespace App\Http\Middleware;

use App\Models\Certificate;
use App\Nfse\Support\Document;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'tenant' => fn () => $this->tenant($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** Empresa corrente, empresas do usuário, permissões e alertas globais. */
    private function tenant(Request $request): ?array
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $company = app(CurrentCompany::class)->get();
        $role = $company ? $user->roleIn($company) : null;

        $certificateWarning = null;
        if ($company) {
            $certificate = Certificate::query()->where('is_active', true)->orderByDesc('valid_to')->first();
            $days = $certificate?->daysToExpire();
            if (! $certificate) {
                $certificateWarning = 'Nenhum certificado digital ativo: as notas não poderão ser emitidas.';
            } elseif ($days < 0) {
                $certificateWarning = 'O certificado digital ativo está vencido.';
            } elseif ($days <= config('nfse.cert_expiry_warning_days')) {
                $certificateWarning = "O certificado digital vence em {$days} dia(s).";
            }
        }

        return [
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->displayName(),
                'cnpj' => Document::format($company->cnpj),
                'environment' => $company->nfse_environment->value,
                'driver' => $company->nfse_driver,
            ] : null,
            'companies' => $user->companies()->where('active', true)->orderBy('legal_name')->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->displayName()]),
            'role' => $role?->value,
            'can' => [
                'manage' => (bool) $role?->canManage(),
                'operate' => (bool) $role?->canOperate(),
            ],
            'certificateWarning' => $certificateWarning,
        ];
    }
}
