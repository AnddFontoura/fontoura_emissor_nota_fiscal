<?php

namespace Tests\Feature\Fiscal;

use App\Enums\InvoiceStatus;
use App\Jobs\IssueInvoiceJob;
use App\Models\Invoice;
use App\Services\InvoicePlanner;
use App\Services\RevenueImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FiscalFixtures;
use Tests\TestCase;

class RequeueStuckInvoicesTest extends TestCase
{
    use FiscalFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->makeSisbrasfuteDatabase();
    }

    /** @return list<Invoice> */
    private function makeInvoices(int $count): array
    {
        $company = $this->makeCompany();
        $this->makeProfile($company);
        $db = DB::connection('sisbras_fixture');
        foreach (range(1, $count) as $i) {
            $user = $db->table('users')->insertGetId(['name' => "Pessoa {$i}", 'email' => "p{$i}@ex.com", 'cpf' => ['52998224725', '11144477735', '39053344705'][$i - 1]]);
            $this->sisbrasRevenue(['user_id' => $user]);
        }
        app(RevenueImporter::class)->sync($this->makeSource($company));

        return app(InvoicePlanner::class)->plan($company)->all();
    }

    public function test_requeues_only_invoices_stuck_in_queue(): void
    {
        [$stuck, $recent, $authorized] = $this->makeInvoices(3);
        Invoice::withoutGlobalScopes()->whereKey($stuck->id)->update(['status' => InvoiceStatus::Queued, 'updated_at' => now()->subHour()]);
        Invoice::withoutGlobalScopes()->whereKey($recent->id)->update(['status' => InvoiceStatus::Queued, 'updated_at' => now()]);
        Invoice::withoutGlobalScopes()->whereKey($authorized->id)->update(['status' => InvoiceStatus::Authorized, 'updated_at' => now()->subHour()]);

        Queue::fake();
        $this->artisan('nfse:requeue')->assertSuccessful();

        Queue::assertPushed(IssueInvoiceJob::class, 1);
        Queue::assertPushed(IssueInvoiceJob::class, fn (IssueInvoiceJob $job) => $job->invoiceId === $stuck->id);
    }

    public function test_dry_run_does_not_dispatch(): void
    {
        [$stuck] = $this->makeInvoices(1);
        Invoice::withoutGlobalScopes()->whereKey($stuck->id)->update(['status' => InvoiceStatus::Queued, 'updated_at' => now()->subHour()]);

        Queue::fake();
        $this->artisan('nfse:requeue --dry-run')->assertSuccessful();

        Queue::assertNothingPushed();
    }
}
