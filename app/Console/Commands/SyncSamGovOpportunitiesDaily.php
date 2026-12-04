<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncSamGovOpportunitiesDaily extends Command
{
    protected $signature = 'samgov:sync-daily';

    protected $description = 'Download every SAM.gov notice posted during the recent week and update the local directory';

    public function handle(): int
    {
        $days = min(365, max(1, (int) config('services.sam_gov.daily_sync_days', 7)));
        $postedTo = Carbon::today()->toDateString();
        $postedFrom = Carbon::today()->subDays($days)->toDateString();

        return $this->call('samgov:sync', [
            '--postedFrom' => $postedFrom,
            '--postedTo' => $postedTo,
        ]);
    }
}
