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
