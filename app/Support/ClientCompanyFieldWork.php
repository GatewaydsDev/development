<?php

namespace App\Support;

use App\Models\ClientCompany;
use App\Models\Employee;
use App\Models\EmployeeCheckIn;
use App\Models\EmployeeWorkSchedule;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Company-scoped field view for a Client Master: names, attendance, and progress.
 * Pay, contact details, and location coordinates are never included.
 */
class ClientCompanyFieldWork
{
    /**
     * @return array{
     *     schedules: list<array<string, mixed>>,
     *     attendance: list<array<string, mixed>>,
     *     progress: list<array<string, mixed>>
     * }
     */
    public static function forCompany(ClientCompany $company): array
    {
        $projectIds = $company->linkedProjects()->pluck('id');
        $schedules = EmployeeWorkSchedule::query()
            ->whereIn('project_id', $projectIds)
            ->with([
                'project:id,name,project_number,project_manager_id',
                'project.projectManager:id,name',
                'foreman:id,name',
                'competentPerson:id,first_name,last_name',
                'qualityControl:id,first_name,last_name',
                'employees:id,first_name,last_name',
            ])
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        $today = now()->toDateString();
        $checkIns = EmployeeCheckIn::query()
            ->whereIn('project_id', $projectIds)
            ->whereDate('work_date', '>=', now()->subDays(14)->toDateString())
            ->with([
                'employee:id,first_name,last_name',
                'project:id,name',
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'employee_id', 'project_id', 'work_date', 'checked_in_at']);

        return [
            'schedules' => $schedules->map(fn (EmployeeWorkSchedule $schedule): array => [
                'project' => $schedule->project?->name,
                'starts_on' => $schedule->starts_on?->toDateString(),
                'ends_on' => $schedule->ends_on?->toDateString(),
                'status_label' => EmployeeWorkSchedule::STATUSES[$schedule->status] ?? ucfirst((string) $schedule->status),
                'people' => self::people($schedule),
            ])->values()->all(),
            'attendance' => self::attendance($schedules, $checkIns, $today),
            'progress' => self::progress($schedules),
        ];
    }

    /**
     * @return list<array{name: string, role: string}>
     */
    private static function people(EmployeeWorkSchedule $schedule): array
    {
        $people = collect();
        $add = function (?string $name, string $role) use ($people): void {
            $name = trim((string) $name);

            if ($name === '') {
                return;
            }

            $key = mb_strtolower($name).'|'.$role;

            if (! $people->has($key)) {
                $people->put($key, ['name' => $name, 'role' => $role]);
            }
        };

        $add($schedule->project?->projectManager?->name, 'Project manager');
        $add($schedule->foreman?->name, 'Foreman');
        $add(self::employeeName($schedule->competentPerson), 'Competent person');
        $add(self::employeeName($schedule->qualityControl), 'Quality control');

        foreach ($schedule->employees as $employee) {
            $add(self::employeeName($employee), 'Crew');
        }

        return $people->values()->all();
    }

    private static function employeeName(?Employee $employee): ?string
    {
        if (! $employee) {
            return null;
        }

        $name = trim($employee->fullName());

        return $name === '' ? null : $name;
    }

    /**
     * @param  Collection<int, EmployeeWorkSchedule>  $schedules
     * @param  Collection<int, EmployeeCheckIn>  $checkIns
     * @return list<array{name: string, project: ?string, date: string, status: string}>
     */
    private static function attendance(Collection $schedules, Collection $checkIns, string $today): array
    {
        $rows = collect();
        $seen = [];

        foreach ($checkIns as $checkIn) {
            $name = self::employeeName($checkIn->employee);

            if ($name === null || $checkIn->work_date === null) {
                continue;
            }

            $date = $checkIn->work_date->toDateString();
            $key = $checkIn->employee_id.'|'.$checkIn->project_id.'|'.$date;
            $seen[$key] = true;
            $rows->push([
                'name' => $name,
                'project' => $checkIn->project?->name,
                'date' => $date,
                'status' => $checkIn->checked_in_at ? 'Present' : 'Absent',
            ]);
        }

        foreach ($schedules as $schedule) {
            if ($schedule->starts_on === null || $schedule->ends_on === null) {
                continue;
            }

            if ($schedule->starts_on->toDateString() > $today || $schedule->ends_on->toDateString() < $today) {
                continue;
            }

            foreach ($schedule->employees as $employee) {
                $key = $employee->id.'|'.$schedule->project_id.'|'.$today;

                if (isset($seen[$key])) {
                    continue;
                }

                $name = self::employeeName($employee);

                if ($name === null) {
                    continue;
                }

                $seen[$key] = true;
                $rows->push([
                    'name' => $name,
                    'project' => $schedule->project?->name,
                    'date' => $today,
                    'status' => 'Absent',
                ]);
            }
        }

        return $rows->sortByDesc('date')->values()->take(80)->all();
    }

    /**
     * @param  Collection<int, EmployeeWorkSchedule>  $schedules
     * @return list<array<string, mixed>>
     */
    private static function progress(Collection $schedules): array
    {
        return $schedules
            ->pluck('project')
            ->filter(fn ($project): bool => $project instanceof Project)
            ->unique('id')
            ->map(function (Project $project): array {
                $progress = ProjectProgress::for($project, true);

                return [
                    'project' => $project->name,
                    'uuid' => $project->uuid,
                    'overall_progress' => $progress['overall_progress'],
                    'tasks_done' => $progress['tasks_done'],
                    'tasks_total' => $progress['tasks_total'],
                    'tasks' => $progress['tasks'],
                    'photos' => $progress['photos'],
                ];
            })
            ->values()
            ->all();
    }
}
