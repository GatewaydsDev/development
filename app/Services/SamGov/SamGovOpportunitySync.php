<?php

namespace App\Services\SamGov;

use App\Exceptions\SamGovException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class SamGovOpportunitySync
{
    public const PAGE_LIMIT = 1000;

    public function __construct(
        private SamGovApiService $api,
        private SamGovOpportunityImporter $importer,
    ) {}

    /**
     * Download every SAM.gov notice in the posted range and store it locally.
     *
     * The requested dates are widened by one day on each side. Each request asks
     * for 1,000 rows, and offset is the page number (0, 1, 2), not a row count.
     * Notices are stored by notice id, so running the same week again updates
     * the same rows.
     *
     * @return array{
     *     imported: int,
     *     updated: int,
     *     skipped: int,
     *     remaining: int|null,
     *     requests: int,
     *     error: string|null,
     *     total_records: int|null,
     *     fetched: int,
     *     deduplicated: int
     * }
     */
    public function run(string $postedFrom, string $postedTo, ?int $maxPages = null): array
    {
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $requests = 0;
        $fetched = 0;
        $totalRecords = null;
        $byNotice = [];

        if (trim((string) config('services.sam_gov.api_key')) === '') {
            return $this->result($imported, $updated, $skipped, null, $requests, 'Set SAM_GOV_API_KEY before searching SAM.gov.', null, 0, 0);
        }

        [$queryFrom, $queryTo] = $this->bufferedRange($postedFrom, $postedTo);
        $maxPages = max(1, $maxPages ?? (int) config('services.sam_gov.sync_max_pages', 50));
        $hitPageCap = false;

        for ($page = 0; $page < $maxPages; $page++) {
            try {
                $payload = $this->api->searchOpportunities([
                    'postedFrom' => $queryFrom,
                    'postedTo' => $queryTo,
                    'limit' => self::PAGE_LIMIT,
                    'offset' => $page,
                ]);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                return $this->finish(
                    $imported,
                    $updated,
                    $skipped,
                    $requests,
                    $totalRecords,
                    $fetched,
                    count($byNotice),
                    SamGovException::redact(is_string($message) ? $message : $exception->getMessage()),
                    true,
                );
            } catch (Throwable $exception) {
                return $this->finish(
                    $imported,
                    $updated,
                    $skipped,
                    $requests,
                    $totalRecords,
                    $fetched,
                    count($byNotice),
                    SamGovException::redact($exception->getMessage()),
                    true,
                );
            }

            $requests++;
            $records = $payload['opportunitiesData'] ?? [];
            $records = is_array($records) ? array_values($records) : [];
            $totalRecords = is_numeric($payload['totalRecords'] ?? null) ? (int) $payload['totalRecords'] : $totalRecords;

            foreach ($records as $record) {
                if (! is_array($record)) {
                    continue;
                }

                $fetched++;
                $noticeId = trim((string) ($record['noticeId'] ?? $record['noticeid'] ?? ''));

                if ($noticeId === '') {
                    continue;
                }

                $byNotice[$noticeId] = isset($byNotice[$noticeId])
                    ? $this->preferNotice($byNotice[$noticeId], $record)
                    : $record;
            }

            $received = count($records);
            $complete = $totalRecords !== null && $fetched >= $totalRecords;

            if ($received < self::PAGE_LIMIT || $complete) {
                break;
            }

            if ($page + 1 >= $maxPages) {
                $hitPageCap = true;

                break;
            }

            $this->pause();
        }

        $counts = $this->importer->import(array_values($byNotice));
        $imported += $counts['imported'];
        $updated += $counts['updated'];
        $skipped += $counts['skipped'];

        return $this->finish(
            $imported,
            $updated,
            $skipped,
            $requests,
            $totalRecords,
            $fetched,
            count($byNotice),
            null,
            $hitPageCap,
        );
    }

    public static function defaultPostedFrom(): string
    {
        return Carbon::today()->subDays(7)->toDateString();
    }

    public static function defaultPostedTo(): string
    {
        return Carbon::today()->toDateString();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function bufferedRange(string $postedFrom, string $postedTo): array
    {
        $from = Carbon::parse($postedFrom)->startOfDay();
        $to = Carbon::parse($postedTo)->startOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $bufferedFrom = $from->copy()->subDay();
        $bufferedTo = $to->copy()->addDay();

        if ($bufferedFrom->copy()->addYear()->lt($bufferedTo)) {
            return [$from->toDateString(), $to->toDateString()];
        }

        return [$bufferedFrom->toDateString(), $bufferedTo->toDateString()];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function preferNotice(array $current, array $incoming): array
    {
        $currentPosted = (string) ($current['postedDate'] ?? $current['posted_date'] ?? '');
        $incomingPosted = (string) ($incoming['postedDate'] ?? $incoming['posted_date'] ?? '');

        return $incomingPosted >= $currentPosted ? $incoming : $current;
    }

    /**
     * @return array{
     *     imported: int,
     *     updated: int,
     *     skipped: int,
     *     remaining: int|null,
     *     requests: int,
     *     error: string|null,
     *     total_records: int|null,
     *     fetched: int,
     *     deduplicated: int
     * }
     */
    private function finish(
        int $imported,
        int $updated,
        int $skipped,
        int $requests,
        ?int $totalRecords,
        int $fetched,
        int $deduplicated,
        ?string $error,
        bool $hitPageCap,
    ): array {
        $remaining = $totalRecords !== null ? max(0, $totalRecords - $fetched) : null;

        Log::info('SAM.gov opportunity sync verification.', [
            'total_records' => $totalRecords,
            'fetched' => $fetched,
            'deduplicated' => $deduplicated,
            'requests' => $requests,
        ]);

        if ($error === null && $totalRecords === null) {
            $error = 'SAM.gov did not return totalRecords, so the download could not be verified.';
        }

        if ($error === null && ($hitPageCap || ($remaining !== null && $remaining > 0))) {
            $error = "SAM.gov reported {$totalRecords} records, but {$fetched} were collected and {$deduplicated} unique notices were saved.";
        }

        if ($error !== null) {
            Log::warning($error, [
                'total_records' => $totalRecords,
                'fetched' => $fetched,
                'deduplicated' => $deduplicated,
            ]);
        }

        return $this->result(
            $imported,
            $updated,
            $skipped,
            $remaining,
            $requests,
            $error,
            $totalRecords,
            $fetched,
            $deduplicated,
        );
    }

    /**
     * @return array{
     *     imported: int,
     *     updated: int,
     *     skipped: int,
     *     remaining: int|null,
     *     requests: int,
     *     error: string|null,
     *     total_records: int|null,
     *     fetched: int,
     *     deduplicated: int
     * }
     */
    private function result(
        int $imported,
        int $updated,
        int $skipped,
        ?int $remaining,
        int $requests,
        ?string $error,
        ?int $totalRecords,
        int $fetched,
        int $deduplicated,
    ): array {
        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'remaining' => $remaining,
            'requests' => $requests,
            'error' => $error,
            'total_records' => $totalRecords,
            'fetched' => $fetched,
            'deduplicated' => $deduplicated,
        ];
    }

    private function pause(): void
    {
        $delay = max(0, (int) config('services.sam_gov.sync_page_delay_ms', 1000));

        if ($delay > 0) {
            usleep($delay * 1000);
        }
    }
}
