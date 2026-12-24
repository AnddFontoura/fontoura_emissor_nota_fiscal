<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\RevenueSource;
use App\Services\RevenueImporter;
use App\Tenancy\CurrentCompany;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncRevenueSourceJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public int $sourceId)
    {
        $this->onQueue(config('queue.queues.import'));
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceId;
    }

    public function handle(RevenueImporter $importer, CurrentCompany $current): void
    {
        $source = RevenueSource::withoutGlobalScopes()->find($this->sourceId);
        if (! $source || ! $source->active) {
            return;
        }

        $current->runAs(Company::findOrFail($source->company_id), fn () => $importer->sync($source));
    }

    public function backoff(): array
    {
        return [60, 300];
    }
}
