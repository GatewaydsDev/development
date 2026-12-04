<?php

namespace App\Console\Commands;

use App\Services\SamGov\SamGovOpportunitySync;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncSamGovOpportunities extends Command
{
    protected $signature = 'samgov:sync
        {--postedFrom= : Posted from date, as YYYY-MM-DD or MM/DD/YYYY}
        {--postedTo= : Posted to date, as YYYY-MM-DD or MM/DD/YYYY}
        {--max-pages=50 : Safety cap. A finished range stops as soon as every record is collected}';

    protected $description = 'Download SAM.gov contract opportunities and store them locally';

    public function handle(SamGovOpportunitySync $sync): int
    {
        if (trim((string) config('services.sam_gov.api_key')) === '') {
            $this->error('SAM.gov API key is missing. Set SAM_GOV_API_KEY in the environment.');

            return self::FAILURE;
        }

        $postedTo = $this->option('postedTo') ?: Carbon::today()->toDateString();
        $postedFrom = $this->option('postedFrom') ?: Carbon::today()->subDays(7)->toDateString();
        $maxPages = max(1, (int) $this->option('max-pages'));

        $this->line("Posted range: {$postedFrom} to {$postedTo}");
        $this->line('Each request asks for 1000 records. The posted range includes one extra day on each side.');

        $result = $sync->run($postedFrom, $postedTo, $maxPages);

        $this->info("Imported: {$result['imported']}");
        $this->line("Updated: {$result['updated']}");
        $this->line("Skipped: {$result['skipped']}");
        $reported = $result['total_records'] === null ? 'not reported' : (string) $result['total_records'];
        $this->line("SAM.gov totalRecords: {$reported}. Fetched: {$result['fetched']}. Deduplicated: {$result['deduplicated']}.");

        if ($result['error'] !== null) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
