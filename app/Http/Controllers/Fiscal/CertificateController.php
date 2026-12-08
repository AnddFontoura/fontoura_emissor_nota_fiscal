<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Nfse\Certificates\CertificateException;
use App\Services\CertificateService;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CertificateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('certificates/Index', [
            'certificates' => Certificate::query()->orderByDesc('valid_to')->get()->map(fn (Certificate $c) => [
                'id' => $c->id,
                'alias' => $c->alias,
                'subject_name' => $c->subject_name,
                'issuer_name' => $c->issuer_name,
                'document' => $c->document,
                'valid_from' => $c->valid_from->format('d/m/Y'),
                'valid_to' => $c->valid_to->format('d/m/Y'),
                'days_to_expire' => $c->daysToExpire(),
                'expired' => $c->isExpired(),
                'is_active' => $c->is_active,
                'thumbprint' => $c->thumbprint,
            ]),
            'warningDays' => config('nfse.cert_expiry_warning_days'),
        ]);
    }

    public function store(Request $request, CertificateService $service, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('manage-company');
        $request->validate([
            'file' => ['required', 'file', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
            'alias' => ['nullable', 'string', 'max:100'],
        ]);

        $extension = strtolower($request->file('file')->getClientOriginalExtension());
        if (! in_array($extension, ['pfx', 'p12'], true)) {
            throw ValidationException::withMessages(['file' => 'Envie o certificado A1 no formato .pfx ou .p12.']);
        }

        try {
            $service->store($current->get(), $request->file('file')->getContent(), $request->input('password'), $request->input('alias'), $request->user()->id);
        } catch (CertificateException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certificado validado e guardado com criptografia.']);

        return back();
    }

    public function activate(Certificate $certificate, CertificateService $service): RedirectResponse
    {
        Gate::authorize('manage-company');

        try {
            $service->activate($certificate);
        } catch (CertificateException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        AuditLog::record('certificate.activated', $certificate);

        return back();
    }

    public function destroy(Certificate $certificate): RedirectResponse
    {
        Gate::authorize('manage-company');
        AuditLog::record('certificate.deleted', $certificate, ['subject' => $certificate->subject_name]);
        $certificate->delete();

        return back();
    }
}
