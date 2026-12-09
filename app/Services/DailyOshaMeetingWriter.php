<?php

namespace App\Services;

use App\Models\DailyOshaMeeting;
use App\Models\DailyOshaMeetingAttendee;
use App\Models\Employee;
use App\Models\OshaSection;
use App\Models\User;
use App\Support\EmployeeAccess;
use App\Support\OshaSectionAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes go through the single-table CRUD views (see DailyOshaMeetingViews::table()).
 * The joined listing views are read-only. Meeting and attendee changes are saved
 * in one DB::transaction() so a signature is never stored without its meeting.
 *
 * Example payload:
 * {
 *   "meeting_date": "2026-12-09",
 *   "meeting_time": "07:00",
 *   "project_id": 15,
 *   "foreman_id": 4,
 *   "osha_section_id": 8,
 *   "installation_type": "Overhead Doors",
 *   "notes": "Crew of four at the loading dock.",
 *   "attendees": [
 *     {
 *       "employee_id": 22,
 *       "employee_name": "Ana Silva",
 *       "signature_data": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==",
 *       "signed_at": "2026-12-09T07:05:00-05:00"
 *     }
 *   ]
 * }
 */
class DailyOshaMeetingWriter
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): DailyOshaMeeting
    {
        return DB::transaction(function () use ($data, $user): DailyOshaMeeting {
            $meeting = DailyOshaMeeting::query()->create([
                'meeting_date' => $data['meeting_date'],
                'meeting_time' => $this->blankToNull($data['meeting_time'] ?? null),
                'project_id' => $data['project_id'],
                'foreman_id' => $data['foreman_id'],
                'osha_section_id' => $data['osha_section_id'],
                'installation_type' => $this->installationType($data),
                'notes' => $this->blankToNull($data['notes'] ?? null),
                'created_by' => $user->id,
            ]);

            $this->syncAttendees($meeting, $data['attendees'] ?? []);
            $this->assignListedForeman($meeting, $data['attendees'] ?? [], $user);

            return $meeting->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DailyOshaMeeting $meeting, array $data, ?User $actor = null): DailyOshaMeeting
    {
        return DB::transaction(function () use ($meeting, $data, $actor): DailyOshaMeeting {
            $fields = [];

            foreach (['meeting_date', 'project_id', 'foreman_id', 'osha_section_id'] as $key) {
                if (array_key_exists($key, $data)) {
                    $fields[$key] = $data[$key];
                }
            }

            if (array_key_exists('meeting_time', $data)) {
                $fields['meeting_time'] = $this->blankToNull($data['meeting_time']);
            }

            if (array_key_exists('notes', $data)) {
                $fields['notes'] = $this->blankToNull($data['notes']);
            }

            if (array_key_exists('installation_type', $data) || array_key_exists('osha_section_id', $data)) {
                $fields['installation_type'] = $this->installationType($data, $meeting);
            }

            if ($fields !== []) {
                $meeting->update($fields);
            }

            if (array_key_exists('attendees', $data)) {
                $this->syncAttendees($meeting, $data['attendees']);
                $this->assignListedForeman($meeting, $data['attendees'], $actor);
            }

            return $meeting->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addAttendee(DailyOshaMeeting $meeting, array $data): DailyOshaMeetingAttendee
    {
        return DB::transaction(function () use ($meeting, $data): DailyOshaMeetingAttendee {
            $next = ((int) $meeting->attendees()->max('sort_order')) + 1;

            return $meeting->attendees()->create($this->attendeeAttributes($data, $next));
        });
    }

    public function removeAttendee(DailyOshaMeeting $meeting, DailyOshaMeetingAttendee $attendee): void
    {
        if ((int) $attendee->daily_osha_meeting_id !== (int) $meeting->id) {
            abort(404);
        }

        if ($meeting->attendees()->count() <= 1) {
            throw ValidationException::withMessages([
                'attendee' => 'A daily meeting needs at least one signed attendee.',
            ]);
        }

        DB::transaction(function () use ($attendee): void {
            $attendee->delete();
        });
    }

    public function delete(DailyOshaMeeting $meeting): void
    {
        DB::transaction(function () use ($meeting): void {
            $meeting->attendees()->delete();
            $meeting->delete();
        });
    }

    /**
     * @param  list<array<string, mixed>>  $attendees
     */
    private function syncAttendees(DailyOshaMeeting $meeting, array $attendees): void
    {
        $keep = [];

        foreach ($attendees as $index => $row) {
            $attributes = $this->attendeeAttributes($row, $index);
            $existing = null;

            if (! empty($row['id'])) {
                $existing = $meeting->attendees()->whereKey($row['id'])->first();
            }

            if ($existing instanceof DailyOshaMeetingAttendee) {
                $existing->update($attributes);
                $keep[] = $existing->id;

                continue;
            }

            $created = $meeting->attendees()->create($attributes);
            $keep[] = $created->id;
        }

        if ($keep === []) {
            return;
        }

        $meeting->attendees()->whereNotIn('id', $keep)->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function installationType(array $data, ?DailyOshaMeeting $meeting = null): ?string
    {
        $chosen = $this->blankToNull($data['installation_type'] ?? null);

        if ($chosen !== null) {
            return $chosen;
        }

        if (! array_key_exists('installation_type', $data) && $meeting instanceof DailyOshaMeeting && ! array_key_exists('osha_section_id', $data)) {
            return $meeting->installation_type;
        }

        $sectionId = $data['osha_section_id'] ?? $meeting?->osha_section_id;
        $types = OshaSection::query()->find($sectionId)?->installation_types ?? [];

        return count($types) === 1 ? $types[0] : null;
    }

    /**
     * The first person in the list is the foreman on site. Later people are the crew.
     * A foreman account keeps the meeting so they can still open the log they recorded.
     *
     * @param  list<array<string, mixed>>  $attendees
     */
    private function assignListedForeman(DailyOshaMeeting $meeting, array $attendees, ?User $actor): void
    {
        $first = $attendees[0] ?? null;

        if (! is_array($first) || empty($first['employee_id'])) {
            return;
        }

        if ($actor instanceof User && EmployeeAccess::isForeman($actor) && ! OshaSectionAccess::canManage($actor)) {
            return;
        }

        $userId = Employee::query()->whereKey($first['employee_id'])->value('user_id');

        if ($userId) {
            $meeting->update(['foreman_id' => $userId]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attendeeAttributes(array $row, int $sortOrder = 0): array
    {
        $signature = trim((string) ($row['signature_data'] ?? ''));
        $signedAt = $row['signed_at'] ?? null;

        if ($signature !== '' && ($signedAt === null || $signedAt === '')) {
            $signedAt = now();
        }

        return [
            'sort_order' => $sortOrder,
            'employee_id' => $row['employee_id'] ?? null,
            'employee_name' => trim((string) ($row['employee_name'] ?? '')),
            'signature_data' => $signature,
            'signed_at' => $signedAt === '' ? null : $signedAt,
        ];
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
