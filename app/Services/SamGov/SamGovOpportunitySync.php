<?php

namespace App\Services\SamGov;

use App\Exceptions\SamGovException;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class SamGovOpportunitySync
{
    public function __construct(
        private SamGovApiService $api,
        private SamGovOpportunityImporter $importer,
    ) {}

    /**
     * Download one limited set of SAM.gov pages and store them locally.
     *
     * @return array{
     *     imported: int,
     *     updated: int,
     *     skipped: int,
     *     remaining: int|null,
     *     requests: int,
     *     error: string|null
     * }
     */
    public function run(string $postedFrom, string $postedTo, int $limit = 10, int $maxPages = 3): array
    {
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $offset = 0;
        $total = null;
        $requests = 0;

        if (trim((string) config('services.sam_gov.api_key')) === '') {
            return $this->result($imported, $updated, $skipped, null, $requests, 'Set SAM_GOV_API_KEY before searching SAM.gov.');
        }

        $limit = min(1000, max(1, $limit));
        $maxPages = min(
            max(1, (int) config('services.sam_gov.sync_max_pages', 10)),
            max(1, $maxPages),
        );

        for ($page = 0; $page < $maxPages; $page++) {
            try {
                $payload = $this->api->searchOpportunities([
                    'postedFrom' => $postedFrom,
                    'postedTo' => $postedTo,
                    'limit' => $limit,
                    'offset' => $offset,
                ]);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                return $this->result(
                    $imported,
                    $updated,
                    $skipped,
                    null,
                    $requests,
                    SamGovException::redact(is_string($message) ? $message : $exception->getMessage()),
                );
            } catch (Throwable $exception) {
                return $this->result(
                    $imported,
                    $updated,
                    $skipped,
                    null,
                    $requests,
                    SamGovException::redact($exception->getMessage()),
                );
            }

            $requests++;
            $records = $payload['opportunitiesData'] ?? [];
            $records = is_array($records) ? array_values($records) : [];
            $counts = $this->importer->import($records);
            $imported += $counts['imported'];
            $updated += $counts['updated'];
            $skipped += $counts['skipped'];
            $total = is_numeric($payload['totalRecords'] ?? null) ? (int) $payload['totalRecords'] : $total;
            $offset += $limit;

            $received = count($records);

            if ($received === 0 || $received < $limit || ($total !== null && $offset >= $total)) {
                break;
            }

            if ($page + 1 < $maxPages) {
                $this->pause();
            }
        }

        $remaining = $total !== null && $offset < $total ? $total - $offset : null;

        return $this->result($imported, $updated, $skipped, $remaining, $requests, null);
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
     * @return array{
     *     imported: int,
     *     updated: int,
     *     skipped: int,
     *     remaining: int|null,
     *     requests: int,
     *     error: string|null
     * }
     */
    private function result(
        int $imported,
        int $updated,
        int $skipped,
        ?int $remaining,
        int $requests,
        ?string $error,
    ): array {
        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'remaining' => $remaining,
            'requests' => $requests,
            'error' => $error,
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
