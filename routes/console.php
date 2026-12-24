<?php

use App\Enums\InvoiceStatus;
use App\Jobs\IssueInvoiceJob;
use App\Jobs\SyncRevenueSourceJob;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\RevenueSource;
use App\Notifications\CertificateExpiringNotification;
use App\Services\InvoicePlanner;
use App\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;

Artisan::command('nfse:sync {--source= : ID da origem (padrão: todas com importação automática)}', function () {
    $query = RevenueSource::withoutGlobalScopes()->where('active', true);
    $this->option('source') ? $query->whereKey($this->option('source')) : $query->where('auto_import', true);

    $query->each(function (RevenueSource $source) {
        SyncRevenueSourceJob::dispatch($source->id);
        $this->info("Sincronização enfileirada: {$source->name} (#{$source->id})");
    });
})->purpose('Importa receitas novas das origens (sisbrasfute)');

Artisan::command('nfse:auto-issue {--force : Ignora o dia configurado}', function (InvoicePlanner $planner, CurrentCompany $current) {
    RevenueSource::withoutGlobalScopes()->where('active', true)->where('auto_issue', true)
        ->each(function (RevenueSource $source) use ($planner, $current) {
            if (! $this->option('force') && now()->day !== $source->issue_day) {
                return;
            }

            $company = Company::findOrFail($source->company_id);
            $invoices = $current->runAs($company, fn () => $planner->plan($company, $source));

            foreach ($invoices as $invoice) {
                $invoice->update(['status' => InvoiceStatus::Queued]);
                IssueInvoiceJob::dispatch($invoice->id);
            }

            $this->info("{$source->name}: {$invoices->count()} nota(s) enfileirada(s).");
        });
})->purpose('Gera e emite automaticamente as notas das origens com emissão automática');

Artisan::command('nfse:certificates-check', function () {
    $limit = now()->addDays(config('nfse.cert_expiry_warning_days'));

    Certificate::withoutGlobalScopes()->where('is_active', true)->where('valid_to', '<=', $limit)
        ->each(function (Certificate $certificate) {
            $company = Company::find($certificate->company_id);
            if (! $company) {
                return;
            }
            $owners = $company->users()->wherePivotIn('role', ['owner', 'admin'])->get();
            Notification::send($owners, new CertificateExpiringNotification($company, $certificate));
            $this->warn("{$company->displayName()}: certificado vence em {$certificate->valid_to->format('d/m/Y')}");
        });
})->purpose('Avisa por e-mail sobre certificados A1 perto do vencimento');

Schedule::command('nfse:sync')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('nfse:auto-issue')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('nfse:certificates-check')->weeklyOn(1, '08:00');

/*
| Fila externa (RabbitMQ/CloudAMQP), mesmo esquema do sisbrasfute.
|
| Na Hostinger não dá para manter um "queue:work" rodando. Os jobs ficam
| guardados no RabbitMQ e, a cada minuto, o agendador (cron do hPanel ->
| schedule:run) sobe um worker por fila que processa o que houver e sai
| (--stop-when-empty / --max-time), sem virar daemon e sem sobrepor a próxima
| execução. Latência máxima de ~1 min. Tentativas/backoff/timeout vêm de cada job.
|
| Só vale com QUEUE_CONNECTION=rabbitmq. No Docker local (fila "database")
| quem processa é o container emissor_nf_worker.
*/
if (config('queue.default') === 'rabbitmq') {
    // Emissão de notas (+ fila padrão, para qualquer outro job sem fila explícita)
    Schedule::command('queue:work rabbitmq --queue='.config('queue.queues.nfse').','.config('queue.queues.default').' --stop-when-empty --max-time=50 --sleep=1')
        ->name('drain-nfse-queue')
        ->everyMinute()
        ->withoutOverlapping(10)
        ->runInBackground();

    // Importação de receitas: fila própria, para uma importação longa não atrasar a emissão
    Schedule::command('queue:work rabbitmq --queue='.config('queue.queues.import').' --stop-when-empty --max-time=50 --sleep=1')
        ->name('drain-import-queue')
        ->everyMinute()
        ->withoutOverlapping(30)
        ->runInBackground();
}
