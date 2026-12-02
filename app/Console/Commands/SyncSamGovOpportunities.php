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
        {--limit=10 : Records requested per page. Maximum 1000}
        {--max-pages=3 : Maximum SAM.gov requests for this run}';

    protected $description = 'Download SAM.gov contract opportunities and store them locally';

    public function handle(SamGovOpportunitySync $sync): int
    {
        if (trim((string) config('services.sam_gov.api_key')) === '') {
            $this->error('SAM.gov API key is missing. Set SAM_GOV_API_KEY in the environment.');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');

        if ($limit < 1 || $limit > 1000) {
            $this->error('The page size must be from 1 to 1000.');

            return self::FAILURE;
        }

        $postedTo = $this->option('postedTo') ?: Carbon::today()->toDateString();
        $postedFrom = $this->option('postedFrom') ?: Carbon::today()->subDays(7)->toDateString();
        $maxPages = min(
            max(1, (int) config('services.sam_gov.sync_max_pages', 10)),
            max(1, (int) $this->option('max-pages')),
        );

        $this->line("Posted range: {$postedFrom} to {$postedTo}");
        $this->line("Page size: {$limit}. Request limit: {$maxPages}.");

        $result = $sync->run($postedFrom, $postedTo, $limit, $maxPages);

        $this->info("Imported: {$result['imported']}");
        $this->line("Updated: {$result['updated']}");
        $this->line("Skipped: {$result['skipped']}");

        if ($result['error'] !== null) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        if ($result['remaining'] !== null && $result['remaining'] > 0) {
            $requestLabel = $maxPages === 1 ? 'request' : 'requests';
            $this->warn("Stopped after {$maxPages} API {$requestLabel}. {$result['remaining']} matching records were not requested.");
        }

        return self::SUCCESS;
    }
}
