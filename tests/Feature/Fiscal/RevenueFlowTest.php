<?php

namespace Tests\Feature\Fiscal;

use App\Enums\InvoiceStatus;
use App\Enums\RevenueEntryStatus;
use App\Models\Invoice;
use App\Models\RevenueEntry;
use App\Services\InvoiceIssuer;
use App\Services\InvoicePlanner;
use App\Services\RevenueImporter;
use App\Services\TaxAssessmentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FiscalFixtures;
use Tests\TestCase;

class RevenueFlowTest extends TestCase
{
    use FiscalFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->makeSisbrasfuteDatabase();
    }

    public function test_imports_only_platform_revenue_with_payer_identification(): void
    {
        $db = DB::connection('sisbras_fixture');
        $joao = $db->table('users')->insertGetId(['name' => 'João', 'email' => 'joao@ex.com', 'cpf' => '529.982.247-25']);
        $semCpf = $db->table('users')->insertGetId(['name' => 'Sem CPF', 'email' => 'x@ex.com', 'cpf' => null]);

        // Jogador paga vaga de R$ 20 + taxa da plataforma R$ 5 (custo bancário R$ 1)
        $this->sisbrasRevenue(['user_id' => $joao]);
        // Convidado anônimo identificado em team_finances
        $guestRev = $this->sisbrasRevenue(['user_id' => null]);
        $guestTx = $db->table('system_revenue')->where('id', $guestRev)->value('wallet_transaction_id');
        $db->table('team_finances')->insert(['wallet_transaction_id' => $guestTx, 'payer_name' => 'Convidado', 'payer_document' => '11144477735']);
        // Usuário sem CPF -> ignorado (política skip)
        $this->sisbrasRevenue(['user_id' => $semCpf]);
        // Taxa de saque: pagador vem de user_payouts
        $db->table('user_payouts')->insert(['id' => 7, 'user_id' => $joao, 'owner_cpf' => '52998224725']);
        $this->sisbrasRevenue(['type' => 'payout_fee', 'amount_cents' => 300, 'fee_cents' => 300, 'system_fee_cents' => 300, 'bank_fee_cents' => 50, 'metadata' => json_encode(['user_payout_id' => 7])], 'auto_payout_fee');

        $company = $this->makeCompany();
        $source = $this->makeSource($company);

        $stats = app(RevenueImporter::class)->sync($source);

        $this->assertSame(4, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);

        $match = RevenueEntry::withoutGlobalScopes()->where('payer_document', '52998224725')->where('revenue_type', 'match_fee')->first();
        $this->assertSame(2600, $match->gross_amount_cents);   // 20 + 5 + 1 movimentados
        $this->assertSame(500, $match->platform_fee_cents);    // só isso é da plataforma
        $this->assertSame(400, $match->net_profit_cents);
        $this->assertSame(500, $match->taxable_amount_cents);

        $payout = RevenueEntry::withoutGlobalScopes()->where('revenue_type', 'auto_payout_fee')->first();
        $this->assertSame('52998224725', $payout->payer_document);
        $this->assertSame(300, $payout->gross_amount_cents);

        // Reimportar não duplica
        $this->assertSame(0, app(RevenueImporter::class)->sync($source->fresh())['imported']);
    }

    public function test_full_cycle_group_issue_refund_and_tax(): void
    {
        $db = DB::connection('sisbras_fixture');
        $joao = $db->table('users')->insertGetId(['name' => 'João', 'email' => 'joao@ex.com', 'cpf' => '52998224725']);
        $maria = $db->table('users')->insertGetId(['name' => 'Maria', 'email' => 'maria@ex.com', 'cpf' => '11144477735']);

        $this->sisbrasRevenue(['user_id' => $joao]);
        $this->sisbrasRevenue(['user_id' => $joao]);
        $this->sisbrasRevenue(['user_id' => $maria, 'system_fee_cents' => 800, 'bank_fee_cents' => 150, 'amount_cents' => 5000]);
        // receita do mês corrente: não entra na nota mensal ainda
        $this->sisbrasRevenue(['user_id' => $maria], at: now()->toDateTimeString());

        $company = $this->makeCompany();
        $this->withCertificate($company);
        $this->makeProfile($company);
        $source = $this->makeSource($company);
        app(RevenueImporter::class)->sync($source);

        $invoices = app(InvoicePlanner::class)->plan($company);
        $this->assertCount(2, $invoices);   // uma por pagador no mês fechado

        $joaoInvoice = $invoices->firstWhere('taker_document', '52998224725');
        $this->assertSame(1000, $joaoInvoice->amount_cents); // 2 x R$ 5,00 — não os R$ 20 das vagas
        $this->assertSame(20, $joaoInvoice->iss_amount_cents);

        foreach ($invoices as $invoice) {
            app(InvoiceIssuer::class)->issue($invoice);
        }

        $joaoInvoice->refresh();
        $this->assertSame(InvoiceStatus::Authorized, $joaoInvoice->status);
        $this->assertSame(1, $joaoInvoice->dps_number);
        $this->assertNotNull($joaoInvoice->access_key);
        Storage::disk('local')->assertExists($joaoInvoice->dps_xml_path);
        $this->assertSame(2, Invoice::withoutGlobalScopes()->max('dps_number'));

        // Estorno na origem marca a nota para avaliação de cancelamento
        $firstTx = RevenueEntry::withoutGlobalScopes()->where('invoice_id', $joaoInvoice->id)->first()->external_transaction_id;
        $db->table('wallet_transactions')->where('id', $firstTx)->update(['status' => 'refunded']);
        $stats = app(RevenueImporter::class)->sync($source->fresh());
        $this->assertSame(1, $stats['flagged']);
        $this->assertTrue($joaoInvoice->fresh()->needs_cancellation);

        // Apuração: base = notas autorizadas (R$ 10 + R$ 8), não o total movimentado
        $competence = CarbonImmutable::now()->subMonth()->startOfMonth();
        $assessment = app(TaxAssessmentService::class)->calculate($company, $competence);
        $this->assertSame(1800, $assessment->tax_base_cents);
        // Total movimentado (vagas + taxas, sem o estornado): R$ 26,00 + R$ 59,50
        $this->assertSame(8550, $assessment->gross_collected_cents);
        $this->assertSame(6.0, $assessment->effective_rate);   // 1ª faixa do Anexo III
        $this->assertSame(108, $assessment->tax_amount_cents);
        $this->assertSame($assessment->tax_amount_cents, array_sum(array_column($assessment->breakdown, 'cents')));

        // Cancelamento devolve as receitas não estornadas para pendente
        app(InvoiceIssuer::class)->cancel($joaoInvoice->fresh(), 1, 'Receita estornada na plataforma de origem');
        $this->assertSame(InvoiceStatus::Cancelled, $joaoInvoice->fresh()->status);
        $this->assertSame(1, RevenueEntry::withoutGlobalScopes()->where('payer_document', '52998224725')->where('status', RevenueEntryStatus::Pending)->count());
        $this->assertSame(1, RevenueEntry::withoutGlobalScopes()->where('payer_document', '52998224725')->where('status', RevenueEntryStatus::Refunded)->count());
    }

    public function test_rejected_invoice_keeps_number_and_can_be_discarded(): void
    {
        $company = $this->makeCompany();
        $this->withCertificate($company);
        $this->makeProfile($company, ['description_template' => '[rejeitar] {payer}']);
        $db = DB::connection('sisbras_fixture');
        $u = $db->table('users')->insertGetId(['name' => 'Ana', 'email' => 'a@ex.com', 'cpf' => '52998224725']);
        $this->sisbrasRevenue(['user_id' => $u]);
        app(RevenueImporter::class)->sync($this->makeSource($company));

        $invoice = app(InvoicePlanner::class)->plan($company)->first();
        app(InvoiceIssuer::class)->issue($invoice);
        $invoice->refresh();

        $this->assertSame(InvoiceStatus::Rejected, $invoice->status);
        $this->assertSame(1, $invoice->dps_number);

        app(InvoiceIssuer::class)->issue($invoice);
        $this->assertSame(1, $invoice->fresh()->dps_number); // reaproveita o número

        app(InvoiceIssuer::class)->discard($invoice->fresh());
        $this->assertSame(RevenueEntryStatus::Pending, RevenueEntry::withoutGlobalScopes()->first()->status);
    }

    public function test_issue_fails_without_certificate(): void
    {
        $company = $this->makeCompany();
        $this->makeProfile($company);
        $db = DB::connection('sisbras_fixture');
        $u = $db->table('users')->insertGetId(['name' => 'Ana', 'email' => 'a@ex.com', 'cpf' => '52998224725']);
        $this->sisbrasRevenue(['user_id' => $u]);
        app(RevenueImporter::class)->sync($this->makeSource($company));

        $invoice = app(InvoicePlanner::class)->plan($company)->first();
        app(InvoiceIssuer::class)->issue($invoice);

        $this->assertSame(InvoiceStatus::Error, $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->dps_number);
    }

    public function test_revenue_without_invoice_still_counts_in_tax_base(): void
    {
        $db = DB::connection('sisbras_fixture');
        $comCpf = $db->table('users')->insertGetId(['name' => 'Ana', 'email' => 'a@ex.com', 'cpf' => '52998224725']);
        $semCpf = $db->table('users')->insertGetId(['name' => 'Sem CPF', 'email' => 'b@ex.com', 'cpf' => null]);
        $this->sisbrasRevenue(['user_id' => $comCpf]);
        $this->sisbrasRevenue(['user_id' => $semCpf]);   // ignorada na emissão
        $this->sisbrasRevenue(['user_id' => $comCpf, 'status' => 'refunded']); // estornada: fora de tudo

        $company = $this->makeCompany();
        $this->withCertificate($company);
        $this->makeProfile($company);
        app(RevenueImporter::class)->sync($this->makeSource($company));
        foreach (app(InvoicePlanner::class)->plan($company) as $invoice) {
            app(InvoiceIssuer::class)->issue($invoice);
        }

        $assessment = app(TaxAssessmentService::class)->calculate($company, CarbonImmutable::now()->subMonth());

        $this->assertSame(500, $assessment->invoiced_revenue_cents);
        $this->assertSame(500, $assessment->unbilled_revenue_cents);
        $this->assertSame(1000, $assessment->tax_base_cents);
        $this->assertStringContainsString('sem NFS-e', $assessment->notes[0]);
    }
}
