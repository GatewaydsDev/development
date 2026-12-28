<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class DailyOshaMeetingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $meetingTime = $this->meeting_time;

        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'meeting_date' => $this->meeting_date ? Carbon::parse($this->meeting_date)->toDateString() : null,
            'meeting_time' => $meetingTime ? substr((string) $meetingTime, 0, 5) : null,
            'project_id' => $this->project_id,
            'project_uuid' => $this->project_uuid ?? null,
            'project_number' => $this->project_number ?? null,
            'project_name' => $this->project_name ?? null,
            'foreman_id' => $this->foreman_id,
            'foreman_name' => $this->foreman_name ?? null,
            'osha_section_id' => $this->osha_section_id,
            'osha_section_uuid' => $this->osha_section_uuid ?? null,
            'topic_title' => $this->topic_title ?? null,
            'osha_code' => $this->osha_code ?? null,
            'installation_type' => $this->installation_type,
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'created_by_name' => $this->created_by_name ?? null,
            'attendee_count' => (int) ($this->attendee_count ?? 0),
            'signed_count' => (int) ($this->signed_count ?? 0),
            'created_at' => $this->created_at ? Carbon::parse($this->created_at)->toIso8601String() : null,
            'updated_at' => $this->updated_at ? Carbon::parse($this->updated_at)->toIso8601String() : null,
        ];

        if (isset($this->topic)) {
            $payload['topic'] = $this->topic;
        }

        if (isset($this->attendees)) {
            $people = collect($this->attendees);
            $payload['attendees'] = DailyOshaMeetingAttendeeResource::collection($people)->resolve();
            $payload['crew'] = $people
                ->pluck('employee_name')
                ->map(fn (mixed $name): string => trim((string) $name))
                ->filter(fn (string $name): bool => $name !== '')
                ->values()
                ->all();
        } else {
            $crew = data_get($this->resource, 'crew', []);
            $payload['crew'] = array_values(is_array($crew) ? $crew : []);
        }

        if ($payload['crew'] !== []) {
            $first = $payload['crew'][0];
            $payload['foreman_name'] = is_array($first) ? ($first['name'] ?? null) : $first;
        }

        return $payload;
    }
}
