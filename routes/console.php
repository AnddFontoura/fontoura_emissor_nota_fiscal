<?php

use App\Enums\InvoiceStatus;
use App\Jobs\IssueInvoiceJob;
use App\Jobs\SyncRevenueSourceJob;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\RevenueSource;
use App\Notifications\CertificateExpiringNotification;
use App\Services\InvoicePlanner;
use App\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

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

Artisan::command('nfse:requeue {--minutes=15 : Só notas paradas em "Na fila" há pelo menos N minutos} {--dry-run : Só mostra, não reenfileira}', function () {
    // Notas em "Na fila" cujo job se perdeu (ex.: enfileirado na fila "database"
    // antes da troca para o RabbitMQ). É seguro reenfileirar: o job ignora nota
    // já autorizada, trava por nota (WithoutOverlapping) e consulta a DPS antes
    // de reenviar, então não há nota duplicada.
    $minutes = (int) $this->option('minutes');
    $ids = Invoice::withoutGlobalScopes()
        ->where('status', InvoiceStatus::Queued)
        ->where('updated_at', '<=', now()->subMinutes($minutes))
        ->orderBy('id')
        ->pluck('id');

    $this->info('Conexão da fila: '.config('queue.default').' | fila de emissão: '.config('queue.queues.nfse'));
    $this->info("Notas paradas em \"Na fila\" há {$minutes}+ min: {$ids->count()}");

    $staleDbJobs = Schema::hasTable('jobs')
        ? DB::table('jobs')->count()
        : 0;
    if (config('queue.default') !== 'database' && $staleDbJobs > 0) {
        $this->warn("Há {$staleDbJobs} job(s) antigos na tabela \"jobs\" (fila database), que ninguém processa em produção.");
        $this->warn('Depois de reenfileirar, limpe com: php artisan queue:clear database --queue=nfse,emissor_nfse,import,emissor_import,default --force');
    }

    if ($this->option('dry-run') || $ids->isEmpty()) {
        return 0;
    }

    $ids->each(fn (int $id) => IssueInvoiceJob::dispatch($id));
    $this->info("{$ids->count()} nota(s) reenfileirada(s). Elas serão emitidas pelo worker da fila (cron, a cada minuto).");

    return 0;
})->purpose('Reenfileira notas presas em "Na fila" (job perdido)');

Artisan::command('rabbitmq:check', function () {
    $config = config('queue.connections.rabbitmq');
    $host = $config['hosts'][0];

    $this->line('Configuração efetiva'.(app()->configurationIsCached() ? ' (do CACHE: rode "php artisan optimize" após mudar o .env)' : '').':');
    $this->table(['Chave', 'Valor'], [
        ['QUEUE_CONNECTION', config('queue.default')],
        ['host', $host['host']],
        ['port', $host['port']],
        ['vhost', $host['vhost']],
        ['user', $host['user']],
        ['password', $host['password'] === '' ? '(vazia)' : strlen((string) $host['password']).' caracteres'],
        ['secure (TLS)', $config['secure'] ? 'sim' : 'não'],
        ['extensão sockets', extension_loaded('sockets') ? 'ok' : 'FALTANDO'],
    ]);

    $otherPorts = [1883 => 'MQTT', 8883 => 'MQTT (TLS)', 61613 => 'STOMP', 61614 => 'STOMP (TLS)', 15672 => 'painel web', 443 => 'HTTPS/painel'];
    if (isset($otherPorts[(int) $host['port']])) {
        $this->warn("A porta {$host['port']} é de {$otherPorts[(int) $host['port']]}, não de AMQP. Use 5671 (amqps, com RABBITMQ_SSL=true).");
    }
    if ($config['secure'] && (int) $host['port'] === 5672) {
        $this->warn('TLS ligado na porta 5672 (porta sem TLS). No CloudAMQP use 5671 com RABBITMQ_SSL=true.');
    }
    if (! $config['secure'] && (int) $host['port'] === 5671) {
        $this->warn('TLS desligado na porta 5671 (porta com TLS). Use RABBITMQ_SSL=true.');
    }

    try {
        $queue = Queue::connection('rabbitmq');
        foreach (config('queue.queues') as $name) {
            $this->info("Conectado. Fila {$name}: ".$queue->size($name).' mensagem(ns).');
        }
    } catch (Throwable $e) {
        $this->error(class_basename($e).': '.$e->getMessage());
        $this->line(match (true) {
            str_contains($e->getMessage(), 'ACCESS_REFUSED') => 'Usuário ou senha incorretos.',
            str_contains($e->getMessage(), 'vhost') => 'Vhost incorreto (no CloudAMQP costuma ser igual ao usuário).',
            str_contains($e->getMessage(), 'Broken pipe'), str_contains($e->getMessage(), 'closed connection') => 'O servidor fechou a conexão: confira usuário/senha/vhost, TLS x porta e o limite de conexões do plano do CloudAMQP.',
            default => 'Confira host, porta e se a Hostinger permite saída na porta.',
        });

        return 1;
    }

    return 0;
})->purpose('Testa a conexão com o RabbitMQ (CloudAMQP) e mostra a configuração efetiva');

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
