<?php

namespace Tests\Feature\Fiscal;

use App\Enums\InvoiceStatus;
use App\Models\User;
use App\Services\InvoiceIssuer;
use App\Services\InvoicePlanner;
use App\Services\RevenueImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\FiscalFixtures;
use Tests\TestCase;
use ZipArchive;

class InvoiceXmlExportTest extends TestCase
{
    use FiscalFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->makeSisbrasfuteDatabase();
    }

    public function test_exports_month_xmls_and_summary_as_zip(): void
    {
        $user = User::factory()->create();
        $company = $this->makeCompany($user);
        $this->withCertificate($company);
        $this->makeProfile($company);

        $db = DB::connection('sisbras_fixture');
        $joao = $db->table('users')->insertGetId(['name' => 'João', 'email' => 'joao@ex.com', 'cpf' => '52998224725']);
        $maria = $db->table('users')->insertGetId(['name' => 'Maria', 'email' => 'maria@ex.com', 'cpf' => '11144477735']);
        $this->sisbrasRevenue(['user_id' => $joao]);
        $this->sisbrasRevenue(['user_id' => $maria]);
        app(RevenueImporter::class)->sync($this->makeSource($company));

        $invoices = app(InvoicePlanner::class)->plan($company);
        $invoices->each(fn ($invoice) => app(InvoiceIssuer::class)->issue($invoice));
        $cancelled = $invoices->firstWhere('taker_document', '11144477735')->fresh();
        app(InvoiceIssuer::class)->cancel($cancelled, 1, 'Erro na emissão');
        $authorized = $invoices->firstWhere('taker_document', '52998224725')->fresh();
        $this->assertSame(InvoiceStatus::Authorized, $authorized->status);

        $competence = CarbonImmutable::now()->subMonth()->format('Y-m');
        $response = $this->actingAs($user)->get("/invoices/xml-export/{$competence}");

        $response->assertOk();
        $response->assertDownload("NFSe-{$competence}.zip");
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));

        $this->assertContains("autorizadas/NFSe-{$authorized->nfse_number}-{$authorized->access_key}.xml", $names);
        $this->assertContains("canceladas/NFSe-{$cancelled->nfse_number}-{$cancelled->access_key}.xml", $names);
        $this->assertContains("canceladas/Pedido-cancelamento-{$cancelled->nfse_number}.xml", $names);
        $this->assertContains('resumo.csv', $names);

        $xml = $zip->getFromName("autorizadas/NFSe-{$authorized->nfse_number}-{$authorized->access_key}.xml");
        $this->assertSame(Storage::disk('local')->get($authorized->nfse_xml_path), $xml);

        $csv = (string) $zip->getFromName('resumo.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($authorized->access_key, $csv);
        $this->assertStringContainsString('Cancelada', $csv);
        $this->assertCount(3, array_filter(explode("\n", trim($csv)))); // cabeçalho + 2 notas
        $zip->close();
    }

    public function test_month_without_invoices_returns_error_message(): void
    {
        $user = User::factory()->create();
        $this->makeCompany($user);

        $this->actingAs($user)->from('/invoices')->get('/invoices/xml-export/2020-01')
            ->assertRedirect('/invoices');
    }

    public function test_invalid_competence_is_not_found(): void
    {
        $user = User::factory()->create();
        $this->makeCompany($user);

        $this->actingAs($user)->get('/invoices/xml-export/2020-1')->assertNotFound();
    }
}
