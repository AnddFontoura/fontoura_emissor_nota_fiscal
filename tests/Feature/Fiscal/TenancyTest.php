<?php

namespace Tests\Feature\Fiscal;

use App\Enums\CompanyRole;
use App\Enums\InvoiceStatus;
use App\Jobs\IssueInvoiceJob;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FiscalFixtures;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use FiscalFixtures, RefreshDatabase;

    private function invoiceFor(int $companyId): Invoice
    {
        return Invoice::withoutGlobalScopes()->create([
            'company_id' => $companyId, 'status' => InvoiceStatus::Draft, 'driver' => 'fake', 'environment' => 'homologacao',
            'competence' => '2026-11-01', 'national_tax_code' => '100501', 'description' => 'x', 'amount_cents' => 100,
        ]);
    }

    public function test_user_without_company_is_sent_to_create_one(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect(route('companies.create'));
    }

    public function test_users_only_see_their_company_data(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $a = $this->makeCompany($alice);
        $b = $this->makeCompany($bob, ['cnpj' => '11444777000161']);
        $invoiceA = $this->invoiceFor($a->id);
        $invoiceB = $this->invoiceFor($b->id);

        $this->actingAs($alice)->get('/invoices/'.$invoiceA->uuid)->assertOk();
        $this->actingAs($alice)->get('/invoices/'.$invoiceB->uuid)->assertNotFound();
        $this->actingAs($alice)->get('/invoices')->assertOk()
            ->assertInertia(fn ($page) => $page->component('invoices/Index')->has('invoices.data', 1));

        // Não pode trocar para uma empresa da qual não é membro
        $this->actingAs($alice)->post("/companies/{$b->id}/switch")->assertForbidden();
    }

    public function test_viewer_cannot_issue_or_manage(): void
    {
        $viewer = User::factory()->create();
        $company = $this->makeCompany($viewer, role: CompanyRole::Viewer);
        $invoice = $this->invoiceFor($company->id);

        $this->actingAs($viewer)->post("/invoices/{$invoice->uuid}/issue")->assertForbidden();
        $this->actingAs($viewer)->put('/company', [])->assertForbidden();
        $this->actingAs($viewer)->get('/dashboard')->assertOk();
    }

    public function test_bulk_retry_requeues_only_failed_invoices(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $company = $this->makeCompany($owner);
        $draft = $this->invoiceFor($company->id);
        $rejected = $this->invoiceFor($company->id);
        $rejected->update(['status' => InvoiceStatus::Rejected]);
        $error = $this->invoiceFor($company->id);
        $error->update(['status' => InvoiceStatus::Error]);

        $this->actingAs($owner)->post('/invoices/issue-all', ['failed' => true])->assertRedirect();

        $this->assertSame(InvoiceStatus::Queued, $rejected->fresh()->status);
        $this->assertSame(InvoiceStatus::Queued, $error->fresh()->status);
        $this->assertSame(InvoiceStatus::Draft, $draft->fresh()->status);
        Queue::assertPushed(IssueInvoiceJob::class, 2);
    }

    public function test_company_creation_makes_user_owner(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/companies', [
            'legal_name' => 'Nova LTDA', 'cnpj' => '11.444.777/0001-61', 'city_ibge_code' => '4106902', 'state' => 'PR',
            'tax_regime' => 'simples_nacional', 'special_tax_regime' => 0, 'nfse_driver' => 'fake',
            'nfse_environment' => 'homologacao', 'dps_series' => '1', 'use_fator_r' => true,
        ])->assertRedirect(route('certificates.index'));

        $this->assertSame(CompanyRole::Owner, $user->fresh()->roleIn($user->fresh()->current_company_id));
    }
}
