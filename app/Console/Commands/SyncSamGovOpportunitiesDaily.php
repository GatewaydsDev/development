<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncSamGovOpportunitiesDaily extends Command
{
    protected $signature = 'samgov:sync-daily';

    protected $description = 'Refresh recently posted SAM.gov opportunities within the daily request budget';

    public function handle(): int
    {
        $days = min(365, max(1, (int) config('services.sam_gov.daily_sync_days', 1)));
        $limit = min(1000, max(1, (int) config('services.sam_gov.daily_sync_limit', 1000)));
        $maxPages = max(1, (int) config('services.sam_gov.daily_sync_max_pages', 1));
        $postedTo = Carbon::today()->toDateString();
        $postedFrom = Carbon::today()->subDays($days)->toDateString();

        return $this->call('samgov:sync', [
            '--postedFrom' => $postedFrom,
            '--postedTo' => $postedTo,
            '--limit' => $limit,
            '--max-pages' => $maxPages,
        ]);
    }
}
