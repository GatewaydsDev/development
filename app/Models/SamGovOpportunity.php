<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class SamGovOpportunity extends Model
{
    protected $fillable = [
        'notice_id',
        'title',
        'solicitation_number',
        'full_parent_path_name',
        'opportunity_type',
        'base_type',
        'posted_date',
        'response_deadline',
        'archive_date',
        'set_aside',
        'naics_code',
        'classification_code',
        'place_of_performance_street',
        'place_of_performance_street2',
        'place_of_performance_city',
        'place_of_performance_state',
        'place_of_performance_zip',
        'ui_link',
        'resource_links',
        'raw_data',
        'scope_of_work',
        'last_synced_at',
    ];

    protected $hidden = [
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'posted_date' => 'datetime',
            'response_deadline' => 'datetime',
            'archive_date' => 'datetime',
            'resource_links' => 'array',
            'raw_data' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function publicUrl(): ?string
    {
        $stored = $this->samGovUrl(is_string($this->ui_link) ? $this->ui_link : null);

        if ($stored !== null) {
            return $stored;
        }

        $noticeId = trim((string) $this->notice_id);

        if (preg_match('/^[A-Za-z0-9-]+$/', $noticeId) !== 1) {
            return null;
        }

        return 'https://sam.gov/opp/'.$noticeId.'/view';
    }

    private function samGovUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if ($scheme !== 'https' || ! is_string($host)) {
            return null;
        }

        $host = strtolower($host);

        if ($host !== 'sam.gov' && ! str_ends_with($host, '.sam.gov')) {
            return null;
        }

        return $url;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public static function streetsFrom(mixed $place): array
    {
        if (! is_array($place)) {
            return [null, null];
        }

        return [
            self::plainText($place['streetAddress'] ?? null),
            self::plainText($place['streetAddress2'] ?? null),
        ];
    }

    public function addressLabel(): string
    {
        $location = $this->locationLabel();
        $parts = array_values(array_filter([
            $this->place_of_performance_street,
            $this->place_of_performance_street2,
            $location === 'Not listed' ? null : $location,
        ], fn (mixed $part): bool => is_string($part) && trim($part) !== ''));

        return $parts === [] ? 'Not listed' : implode(', ', $parts);
    }

    public function documentCount(): int
    {
        return is_array($this->resource_links) ? count($this->resource_links) : 0;
    }

    private static function plainText(mixed $value): ?string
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

        return mb_strlen($value) > 255 ? mb_substr($value, 0, 255) : $value;
    }

    public function locationLabel(): string
    {
        $parts = array_values(array_filter([
            $this->place_of_performance_city,
            $this->place_of_performance_state,
            $this->place_of_performance_zip,
        ], fn (mixed $part): bool => is_string($part) && trim($part) !== ''));

        return $parts === [] ? 'Not listed' : implode(', ', $parts);
    }

    public function statusLabel(): string
    {
        $raw = $this->raw_data;
        $active = is_array($raw) ? ($raw['active'] ?? null) : null;

        if (is_string($active) && strcasecmp(trim($active), 'Yes') === 0) {
            return 'Open';
        }

        if (is_string($active) && strcasecmp(trim($active), 'No') === 0) {
            return 'Closed';
        }

        if ($this->response_deadline instanceof Carbon) {
            return $this->response_deadline->greaterThanOrEqualTo(now()) ? 'Open' : 'Closed';
        }

        return 'Not listed';
    }
}
