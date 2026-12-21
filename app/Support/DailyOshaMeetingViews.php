<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SELECT uses v_daily_osha_meetings and v_daily_osha_meeting_attendees.
 * Those joins are not updatable, so INSERT, UPDATE, and DELETE go through the
 * single-table views named in table() and DailyOshaMeetingWriter's transaction.
 * SQLite tests have no views, so the same column list is built with joins.
 */
class DailyOshaMeetingViews
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
            ['v_daily_osha_meetings'],
        ) !== null;
    }

    public static function table(string $base): string
    {
        if (! self::available()) {
            return $base;
        }

        return match ($base) {
            'daily_osha_meetings' => 'v_daily_osha_meeting_crud',
            'daily_osha_meeting_attendees' => 'v_daily_osha_meeting_attendee_crud',
            default => $base,
        };
    }

    public static function listing(): Builder
    {
        $inner = self::available()
            ? DB::table('v_daily_osha_meetings')
            : self::joinedMeetings();

        return DB::query()->fromSub($inner, 'daily_osha_meetings_listing');
    }

    public static function attachCrew(LengthAwarePaginator $page): LengthAwarePaginator
    {
        $ids = collect($page->items())->pluck('id')->filter()->all();

        if ($ids === []) {
            return $page;
        }

        $attendees = DB::table('daily_osha_meeting_attendees')
            ->whereIn('daily_osha_meeting_id', $ids)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['daily_osha_meeting_id', 'employee_id', 'employee_name']);
        $employeeIds = $attendees->pluck('employee_id')->filter()->unique()->values();
        $employees = $employeeIds->isEmpty()
            ? collect()
            : Employee::query()
                ->whereIn('id', $employeeIds)
                ->with([
                    'jobTitle:id,name',
                    'skills:id,name',
                ])
                ->get(['id', 'job_title', 'job_title_id'])
                ->keyBy('id');
        $grouped = $attendees->groupBy(fn (object $row): int => (int) $row->daily_osha_meeting_id);

        foreach ($page->items() as $row) {
            $crew = collect($grouped->get((int) $row->id, []))
                ->map(function (object $attendee) use ($employees): ?array {
                    $name = trim((string) $attendee->employee_name);

                    if ($name === '') {
                        return null;
                    }

                    $employee = $attendee->employee_id ? $employees->get((int) $attendee->employee_id) : null;
                    $position = trim((string) ($employee?->jobTitle?->name ?: $employee?->job_title));

                    return [
                        'name' => $name,
                        'position' => $position !== '' ? $position : null,
                        'skills' => $employee
                            ? $employee->skills->sortBy('name')->pluck('name')->values()->all()
                            : [],
                    ];
                })
                ->filter()
                ->values()
                ->all();
            $row->crew = $crew;

            if ($crew !== []) {
                $row->foreman_name = $crew[0]['name'];
            }
        }

        return $page;
    }

    public static function attendees(): Builder
    {
        $inner = self::available()
            ? DB::table('v_daily_osha_meeting_attendees')
            : self::joinedAttendees();

        return DB::query()->fromSub($inner, 'daily_osha_meeting_attendees_listing');
    }

    public static function filtered(Request $request, User $user): Builder
    {
        $search = trim((string) $request->query('search', ''));
        $date = trim((string) $request->query('date', ''));
        $from = trim((string) $request->query('from_date', ''));
        $to = trim((string) $request->query('to_date', ''));
        $projectId = $request->query('project_id');
        $foremanId = $request->query('foreman_id');
        $sectionId = $request->query('osha_section_id');
        $installation = trim((string) $request->query('installation_type', $request->query('installation', '')));

        $query = self::listing();

        if (EmployeeAccess::isForeman($user) && ! OshaSectionAccess::canManage($user)) {
            $query->where('foreman_id', $user->id);
        } elseif (ClientPortalAccess::canOpen($user)) {
            $query->whereIn('project_id', ClientPortalAccess::projects($user)->select('projects.id'));
        } elseif (! $user->bypassesPermissionChecks()) {
            $query->where(function (Builder $query) use ($user): void {
                $query->whereNull('project_id')
                    ->orWhereNotExists(function (Builder $access): void {
                        $access->selectRaw('1')
                            ->from('project_access_users')
                            ->whereColumn('project_access_users.project_id', 'daily_osha_meetings_listing.project_id');
                    })
                    ->orWhereExists(function (Builder $access) use ($user): void {
                        $access->selectRaw('1')
                            ->from('project_access_users')
                            ->whereColumn('project_access_users.project_id', 'daily_osha_meetings_listing.project_id')
                            ->where('project_access_users.user_id', $user->id);
                    });
            });
        }

        if ($date !== '') {
            $query->whereDate('meeting_date', $date);
        } else {
            if ($from !== '') {
                $query->whereDate('meeting_date', '>=', $from);
            }

            if ($to !== '') {
                $query->whereDate('meeting_date', '<=', $to);
            }
        }

        if (is_numeric($projectId)) {
            $query->where('project_id', (int) $projectId);
        }

        if (is_numeric($foremanId) && ! (EmployeeAccess::isForeman($user) && ! OshaSectionAccess::canManage($user))) {
            $query->where('foreman_id', (int) $foremanId);
        }

        if (is_numeric($sectionId)) {
            $query->where('osha_section_id', (int) $sectionId);
        }

        if ($installation !== '') {
            $query->where('installation_type', $installation);
        }

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query
                    ->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_number', 'like', "%{$search}%")
                    ->orWhere('foreman_name', 'like', "%{$search}%")
                    ->orWhere('topic_title', 'like', "%{$search}%")
                    ->orWhere('osha_code', 'like', "%{$search}%")
                    ->orWhere('installation_type', 'like', "%{$search}%")
                    ->orWhereExists(function (Builder $attendees) use ($search): void {
                        $attendees
                            ->from('daily_osha_meeting_attendees')
                            ->whereColumn('daily_osha_meeting_attendees.daily_osha_meeting_id', 'daily_osha_meetings_listing.id')
                            ->where('employee_name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderByDesc('meeting_date')->orderByDesc('id');
    }

    private static function joinedMeetings(): Builder
    {
        return DB::table('daily_osha_meetings as m')
            ->leftJoin('projects as p', 'p.id', '=', 'm.project_id')
            ->leftJoin('users as f', 'f.id', '=', 'm.foreman_id')
            ->leftJoin('osha_sections as s', function ($join): void {
                $join->on('s.id', '=', 'm.osha_section_id')->whereNull('s.deleted_at');
            })
            ->leftJoin('users as cb', 'cb.id', '=', 'm.created_by')
            ->select([
                'm.id',
                'm.uuid',
                'm.meeting_date',
                'm.meeting_time',
                'm.project_id',
                'p.uuid as project_uuid',
                'p.project_number',
                'p.name as project_name',
                'm.foreman_id',
                'f.name as foreman_name',
                'm.osha_section_id',
                's.uuid as osha_section_uuid',
                's.title as topic_title',
                's.osha_code',
                'm.installation_type',
                'm.notes',
                'm.created_by',
                'cb.name as created_by_name',
                'm.created_at',
                'm.updated_at',
            ])
            ->selectRaw('(select count(*) from daily_osha_meeting_attendees a where a.daily_osha_meeting_id = m.id) as attendee_count')
            ->selectRaw("(select count(*) from daily_osha_meeting_attendees a where a.daily_osha_meeting_id = m.id and a.signature_data is not null and a.signature_data <> '') as signed_count");
    }

    private static function joinedAttendees(): Builder
    {
        return DB::table('daily_osha_meeting_attendees as a')
            ->join('daily_osha_meetings as m', 'm.id', '=', 'a.daily_osha_meeting_id')
            ->leftJoin('projects as p', 'p.id', '=', 'm.project_id')
            ->leftJoin('users as f', 'f.id', '=', 'm.foreman_id')
            ->leftJoin('osha_sections as s', function ($join): void {
                $join->on('s.id', '=', 'm.osha_section_id')->whereNull('s.deleted_at');
            })
            ->leftJoin('employees as e', 'e.id', '=', 'a.employee_id')
            ->select([
                'a.id',
                'a.uuid',
                'a.daily_osha_meeting_id',
                'a.sort_order',
                'm.uuid as meeting_uuid',
                'm.meeting_date',
                'm.meeting_time',
                'm.project_id',
                'p.project_number',
                'p.name as project_name',
                'm.foreman_id',
                'f.name as foreman_name',
                'm.osha_section_id',
                's.title as topic_title',
                's.osha_code',
                'm.installation_type',
                'a.employee_id',
                'e.uuid as employee_uuid',
                'a.employee_name',
                'a.signature_data',
                'a.signed_at',
                'a.created_at',
                'a.updated_at',
            ])
            ->selectRaw("case when a.signature_data is not null and a.signature_data <> '' then 1 else 0 end as has_signature");
    }
}
