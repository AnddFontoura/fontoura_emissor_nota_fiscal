<?php

use App\Http\Controllers\Fiscal\CertificateController;
use App\Http\Controllers\Fiscal\CompanyController;
use App\Http\Controllers\Fiscal\DashboardController;
use App\Http\Controllers\Fiscal\InvoiceController;
use App\Http\Controllers\Fiscal\MemberController;
use App\Http\Controllers\Fiscal\RevenueEntryController;
use App\Http\Controllers\Fiscal\RevenueSourceController;
use App\Http\Controllers\Fiscal\ServiceProfileController;
use App\Http\Controllers\Fiscal\TaxAssessmentController;
use Illuminate\Support\Facades\Route;

// redirect()->route() gera URL absoluta (com a subpasta, quando houver);
// Route::redirect() devolve um Location relativo à raiz do domínio.
Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Empresas: listar/criar não exigem empresa selecionada
    Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::post('companies/{company}/switch', [CompanyController::class, 'switch'])
        ->withoutScopedBindings()->name('companies.switch');

    Route::middleware('company')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('company', [CompanyController::class, 'edit'])->name('company.edit');
        Route::put('company', [CompanyController::class, 'update'])->name('company.update');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::post('members', [MemberController::class, 'store'])->name('members.store');
        Route::put('members/{user}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{user}', [MemberController::class, 'destroy'])->name('members.destroy');

        Route::get('certificates', [CertificateController::class, 'index'])->name('certificates.index');
        Route::post('certificates', [CertificateController::class, 'store'])->name('certificates.store');
        Route::post('certificates/{certificate}/activate', [CertificateController::class, 'activate'])->name('certificates.activate');
        Route::delete('certificates/{certificate}', [CertificateController::class, 'destroy'])->name('certificates.destroy');

        Route::get('service-profiles', [ServiceProfileController::class, 'index'])->name('service-profiles.index');
        Route::post('service-profiles', [ServiceProfileController::class, 'store'])->name('service-profiles.store');
        Route::put('service-profiles/{serviceProfile}', [ServiceProfileController::class, 'update'])->name('service-profiles.update');
        Route::delete('service-profiles/{serviceProfile}', [ServiceProfileController::class, 'destroy'])->name('service-profiles.destroy');

        Route::resource('sources', RevenueSourceController::class)->except('show');
        Route::post('sources/{source}/test', [RevenueSourceController::class, 'test'])->name('sources.test');
        Route::post('sources/{source}/sync', [RevenueSourceController::class, 'sync'])->name('sources.sync');

        Route::get('revenue', [RevenueEntryController::class, 'index'])->name('revenue.index');
        Route::post('revenue/generate', [RevenueEntryController::class, 'generate'])->name('revenue.generate');

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices/issue-all', [InvoiceController::class, 'issueAll'])->name('invoices.issue-all');
        Route::get('invoices/xml-export/{competence}', [InvoiceController::class, 'xmlExport'])->where('competence', '\d{4}-\d{2}')->name('invoices.xml-export');
        Route::get('invoices/{invoice:uuid}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('invoices/{invoice:uuid}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice:uuid}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::delete('invoices/{invoice:uuid}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::get('invoices/{invoice:uuid}/xml/{kind}', [InvoiceController::class, 'xml'])->whereIn('kind', ['dps', 'nfse'])->name('invoices.xml');
        Route::get('invoices/{invoice:uuid}/danfse', [InvoiceController::class, 'danfse'])->name('invoices.danfse');

        Route::get('taxes', [TaxAssessmentController::class, 'index'])->name('taxes.index');
        Route::post('taxes', [TaxAssessmentController::class, 'calculate'])->name('taxes.calculate');
        Route::get('taxes/{competence}', [TaxAssessmentController::class, 'show'])->where('competence', '\d{4}-\d{2}')->name('taxes.show');
        Route::put('taxes/{assessment}/status', [TaxAssessmentController::class, 'updateStatus'])->name('taxes.status');
    });
});

require __DIR__.'/settings.php';
