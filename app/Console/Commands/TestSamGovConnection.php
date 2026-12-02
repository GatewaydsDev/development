<?php

namespace App\Console\Commands;

use App\Exceptions\SamGovException;
use App\Services\SamGov\SamGovApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

class TestSamGovConnection extends Command
{
    protected $signature = 'samgov:test-connection';

    protected $description = 'Check that the SAM.gov Opportunities API accepts the configured key';

    public function handle(SamGovApiService $samGov): int
    {
        if (trim((string) config('services.sam_gov.api_key')) === '') {
            $this->error('SAM.gov API key is missing. Set SAM_GOV_API_KEY in the environment.');

            return self::FAILURE;
        }

        $postedTo = Carbon::today();
        $postedFrom = $postedTo->copy()->subDays(7);

        try {
            $result = $samGov->searchOpportunities([
                'postedFrom' => $postedFrom->toDateString(),
                'postedTo' => $postedTo->toDateString(),
                'limit' => 5,
                'offset' => 0,
            ]);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->error(SamGovException::redact(is_string($message) ? $message : $exception->getMessage()));

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error(SamGovException::redact($exception->getMessage()));

            return self::FAILURE;
        }

        $records = $result['opportunitiesData'] ?? [];
        $records = is_array($records) ? $records : [];
        $first = isset($records[0]) && is_array($records[0]) ? $records[0] : null;

        $this->info('SAM.gov connection succeeded.');
        $this->line('Records returned: '.count($records));

        if ($first === null) {
            $this->line('No opportunity title or notice ID was returned.');

            return self::SUCCESS;
        }

        $title = trim((string) ($first['title'] ?? ''));
        $noticeId = trim((string) ($first['noticeId'] ?? ''));

        $this->line('Title: '.($title !== '' ? $title : 'not provided'));
        $this->line('Notice ID: '.($noticeId !== '' ? $noticeId : 'not provided'));

        return self::SUCCESS;
    }
}
