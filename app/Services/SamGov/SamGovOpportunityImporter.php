<?php

namespace App\Services\SamGov;

use App\Models\SamGovOpportunity;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class SamGovOpportunityImporter
{
    /**
     * Store opportunities returned by the SAM.gov search.
     *
     * Each record is matched on notice_id, so running the import again updates
     * the same row instead of creating a duplicate. The original opportunity
     * object is kept in raw_data.
     *
     * @param  list<mixed>  $opportunities
     * @return array{imported: int, updated: int, skipped: int}
     */
    public function import(array $opportunities): array
    {
        $imported = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($opportunities as $opportunity) {
            $attributes = $this->attributes($opportunity);

            if ($attributes === null) {
                $skipped++;

                continue;
            }

            $created = DB::transaction(function () use ($attributes): bool {
                $record = SamGovOpportunity::query()->updateOrCreate(
                    ['notice_id' => $attributes['notice_id']],
                    $attributes,
                );

                return $record->wasRecentlyCreated;
            });

            if ($created) {
                $imported++;
            } else {
                $updated++;
            }
        }

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function attributes(mixed $opportunity): ?array
    {
        if (! is_array($opportunity)) {
            return null;
        }

        $noticeId = $this->text($opportunity['noticeId'] ?? $opportunity['noticeid'] ?? null, 255);

        if ($noticeId === null) {
            return null;
        }

        $title = $this->text($opportunity['title'] ?? null, 255);

        if ($title === null) {
            return null;
        }

        $place = is_array($opportunity['placeOfPerformance'] ?? null)
            ? $opportunity['placeOfPerformance']
            : [];
        [$street, $street2] = SamGovOpportunity::streetsFrom($place);

        return [
            'notice_id' => $noticeId,
            'title' => $title,
            'solicitation_number' => $this->text($opportunity['solicitationNumber'] ?? null, 255),
            'full_parent_path_name' => $this->text($opportunity['fullParentPathName'] ?? null, 65000),
            'opportunity_type' => $this->text($opportunity['type'] ?? $opportunity['opportunityType'] ?? null, 255),
            'base_type' => $this->text($opportunity['baseType'] ?? null, 255),
            'posted_date' => $this->date($opportunity['postedDate'] ?? null),
            'response_deadline' => $this->date(
                $opportunity['responseDeadLine']
                    ?? $opportunity['responseDeadline']
                    ?? $opportunity['reponseDeadLine']
                    ?? null
            ),
            'archive_date' => $this->date($opportunity['archiveDate'] ?? null),
            'set_aside' => $this->text(
                $opportunity['typeOfSetAsideDescription']
                    ?? $opportunity['setAside']
                    ?? $opportunity['typeOfSetAside']
                    ?? null,
                255,
            ),
            'naics_code' => $this->text($opportunity['naicsCode'] ?? null, 255),
            'classification_code' => $this->text($opportunity['classificationCode'] ?? null, 255),
            'place_of_performance_street' => $street,
            'place_of_performance_street2' => $street2,
            'place_of_performance_city' => $this->text($place['city'] ?? null, 255),
            'place_of_performance_state' => $this->state($place['state'] ?? null),
            'place_of_performance_zip' => $this->text($place['zip'] ?? null, 255),
            'ui_link' => $this->url($opportunity['uiLink'] ?? null),
            'resource_links' => $this->links($opportunity['resourceLinks'] ?? null),
            'raw_data' => $opportunity,
            'last_synced_at' => now(),
        ];
    }

    private function state(mixed $value): ?string
    {
        if (is_array($value)) {
            return $this->text($value['code'] ?? $value['name'] ?? null, 255);
        }

        return $this->text($value, 255);
    }

    private function text(mixed $value, int $limit): ?string
    {
        if (is_array($value)) {
            $value = $value['name'] ?? $value['code'] ?? null;
        }

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || strtolower($value) === 'null') {
            return null;
        }

        return mb_strlen($value) > $limit ? mb_substr($value, 0, $limit) : $value;
    }

    private function url(mixed $value): ?string
    {
        $url = $this->text($value, 65000);

        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }

    /**
     * @return list<string>|null
     */
    private function links(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $links = [];

        foreach ($value as $link) {
            $url = $this->url($link);

            if ($url !== null) {
                $links[] = $url;
            }
        }

        $links = array_values(array_unique($links));

        return $links === [] ? null : $links;
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || strtolower($value) === 'null') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
