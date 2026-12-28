<?php

namespace App\Support;

use App\Models\DailyTaskCompletion;
use App\Models\DailyTaskPhoto;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Project;
use App\Models\ProjectClientPhoto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Client-safe view of how a job is going: crew, task progress and photos.
 * It never exposes pay rates, contact details or internal notes.
 */
class ProjectProgress
{
    private const PHOTO_LIMIT = 48;

    /**
     * @return array<string, mixed>
     */
    public static function for(Project $project, bool $clientVisibleOnly = false): array
    {
        $today = now()->toDateString();

        $schedules = EmployeeWorkSchedule::query()
            ->where('project_id', $project->id)
            ->with([
                'foreman:id,name',
                'competentPerson.jobTitle',
                'qualityControl.jobTitle',
                'employees.jobTitle',
                'dailyTasks' => fn ($query) => $query->active()->ordered(),
            ])
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get();

        $completions = DailyTaskCompletion::query()
            ->whereIn('employee_work_schedule_id', $schedules->pluck('id'))
            ->orderBy('work_date')
            ->orderBy('id')
            ->get();

        $tasks = self::tasks($schedules, $completions);

        return [
            'overall_progress' => $tasks->isEmpty() ? null : (int) round($tasks->avg('progress')),
            'tasks_total' => $tasks->count(),
            'tasks_done' => $tasks->where('status', DailyTaskCompletion::STATUS_COMPLETED)->count(),
            'is_working_today' => $schedules->contains(fn (EmployeeWorkSchedule $schedule): bool => $schedule->status === EmployeeWorkSchedule::STATUS_ACTIVE
                && $schedule->starts_on->toDateString() <= $today
                && $schedule->ends_on->toDateString() >= $today),
            'schedules' => $schedules->map(fn (EmployeeWorkSchedule $schedule): array => [
                'uuid' => $schedule->uuid,
                'starts_on' => $schedule->starts_on?->toDateString(),
                'ends_on' => $schedule->ends_on?->toDateString(),
                'status' => $schedule->status,
                'status_label' => EmployeeWorkSchedule::STATUSES[$schedule->status] ?? ucfirst((string) $schedule->status),
                'foreman' => $schedule->foreman?->name,
                'crew' => self::crew($schedule),
            ])->values()->all(),
            'tasks' => $tasks->values()->all(),
            'photos' => self::photos($project, $completions, $clientVisibleOnly, false),
            'videos' => self::photos($project, $completions, $clientVisibleOnly, true),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function tasks(Collection $schedules, Collection $completions): Collection
    {
        $tasks = collect();

        foreach ($schedules as $schedule) {
            foreach ($schedule->dailyTasks as $task) {
                $latest = $completions
                    ->where('employee_work_schedule_id', $schedule->id)
                    ->where('daily_task_id', $task->id)
                    ->last();

                $status = $latest?->status ?? DailyTaskCompletion::STATUS_PENDING;
                $progress = $status === DailyTaskCompletion::STATUS_COMPLETED
                    ? 100
                    : (int) ($latest?->progress ?? 0);

                $tasks->push([
                    'key' => $schedule->id.'-'.$task->id,
                    'title' => $task->title,
                    'status' => $status,
                    'status_label' => DailyTaskCompletion::STATUSES[$status] ?? ucfirst($status),
                    'progress' => max(0, min(100, $progress)),
                    'updated_on' => $latest?->work_date?->toDateString(),
                ]);
            }
        }

        return $tasks;
    }

    /**
     * @return list<array{name: string, job_title: ?string, role: string}>
     */
    private static function crew(EmployeeWorkSchedule $schedule): array
    {
        $members = collect();

        $add = function (?Employee $employee, string $role) use ($members): void {
            if ($employee && ! $members->has($employee->id.'-'.$role)) {
                $members->put($employee->id.'-'.$role, [
                    'name' => $employee->fullName(),
                    'job_title' => $employee->jobTitle?->name ?? $employee->job_title,
                    'role' => $role,
                ]);
            }
        };

        $add($schedule->competentPerson, 'Competent person');
        $add($schedule->qualityControl, 'Quality control');

        foreach ($schedule->employees as $employee) {
            $add($employee, 'Crew');
        }

        return $members->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function photos(Project $project, Collection $completions, bool $clientVisibleOnly, bool $videosOnly = false): array
    {
        $byCompletion = $completions->keyBy('id');

        $photos = DailyTaskPhoto::query()
            ->whereIn('daily_task_completion_id', $byCompletion->keys())
            ->when(
                $clientVisibleOnly && Schema::hasColumn('daily_task_photos', 'client_visible'),
                fn ($query) => $query->where('client_visible', true)->where('is_draft', false),
            )
            ->with('completion.task:id,title')
            ->latest('id')
            ->limit(self::PHOTO_LIMIT)
            ->get()
            ->filter(fn (DailyTaskPhoto $photo): bool => self::isVideo($photo->mime_type, $photo->original_name ?? $photo->path) === $videosOnly)
            ->map(fn (DailyTaskPhoto $photo): array => [
                'uuid' => $photo->uuid,
                'caption' => $photo->caption,
                'task' => $photo->completion?->task?->title,
                'taken_at' => ($photo->taken_at ?? $photo->created_at)?->toDateTimeString(),
                'work_date' => $photo->completion?->work_date?->toDateString(),
                'source' => 'job',
                'kind' => $videosOnly ? 'video' : 'photo',
            ]);

        if ($clientVisibleOnly && Schema::hasTable('project_client_photos')) {
            $clientPhotos = ProjectClientPhoto::query()
                ->where('project_id', $project->id)
                ->where('client_visible', true)
                ->where('is_draft', false)
                ->latest('id')
                ->limit(self::PHOTO_LIMIT)
                ->get()
                ->filter(fn (ProjectClientPhoto $photo): bool => self::isVideo($photo->mime_type, $photo->original_name ?? $photo->path) === $videosOnly)
                ->map(fn (ProjectClientPhoto $photo): array => [
                    'uuid' => $photo->uuid,
                    'caption' => $photo->caption,
                    'task' => 'Client photo',
                    'taken_at' => $photo->created_at?->toDateTimeString(),
                    'work_date' => $photo->created_at?->toDateString(),
                    'source' => 'client',
                    'kind' => $videosOnly ? 'video' : 'photo',
                ]);

            $photos = $photos->concat($clientPhotos)->sortByDesc('taken_at')->take(self::PHOTO_LIMIT)->values();
        }

        return $photos->values()->all();
    }

    public static function isVideo(?string $mime, ?string $name): bool
    {
        if (is_string($mime) && str_starts_with(strtolower($mime), 'video/')) {
            return true;
        }

        $extension = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));

        return in_array($extension, ['mp4', 'mov', 'webm', 'm4v'], true);
    }
}
