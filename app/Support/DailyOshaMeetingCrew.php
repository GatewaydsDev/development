<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\User;

class DailyOshaMeetingCrew
{
    /**
     * Employees assigned on the work schedule that covers this project and date.
     *
     * @return list<array{employee_id: int, employee_name: string}>
     */
    public static function forProjectDate(User $user, int $projectId, string $date): array
    {
        $schedules = EmployeeAccess::scopeVisibleSchedules(
            EmployeeWorkSchedule::query()
                ->covering($date)
                ->where('project_id', $projectId)
                ->where(function ($query): void {
                    $query
                        ->whereNull('status')
                        ->orWhere('status', '!=', EmployeeWorkSchedule::STATUS_INACTIVE);
                }),
            $user,
        )->with(['employees' => fn ($query) => $query->orderBy('first_name')->orderBy('last_name')])->get();

        $foreman = [];
        $crew = [];

        foreach ($schedules as $schedule) {
            $lead = Employee::query()->where('user_id', $schedule->foreman_user_id)->first();

            if ($lead instanceof Employee && ! isset($foreman[$lead->id])) {
                $foreman[$lead->id] = [
                    'employee_id' => $lead->id,
                    'employee_name' => $lead->fullName(),
                ];
            }

            foreach ($schedule->employees as $employee) {
                if (! $employee instanceof Employee || isset($foreman[$employee->id]) || isset($crew[$employee->id])) {
                    continue;
                }

                $crew[$employee->id] = [
                    'employee_id' => $employee->id,
                    'employee_name' => $employee->fullName(),
                ];
            }
        }

        return array_values($foreman + $crew);
    }
}
