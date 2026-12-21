<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\UserActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserEmployeeLink
{
    /**
     * Keep users.employee_id and employees.user_id pointing at the same pair.
     * An empty employee unlinks the login. Job title is left alone.
     *
     * @return array{changed: bool, action: string|null, previous_id: int|null, employee_id: int|null}
     */
    public static function sync(User $user, ?Employee $employee, ?Request $request = null): array
    {
        $previousId = $user->employee_id ? (int) $user->employee_id : null;

        if ($previousId === null) {
            $legacyId = Employee::query()->where('user_id', $user->id)->value('id');
            $previousId = $legacyId ? (int) $legacyId : null;
        }

        $nextId = $employee?->id ? (int) $employee->id : null;

        if ($previousId === $nextId) {
            if ($employee !== null && (int) $employee->user_id !== (int) $user->id) {
                self::write($user, $employee);
            }

            return [
                'changed' => false,
                'action' => null,
                'previous_id' => $previousId,
                'employee_id' => $nextId,
            ];
        }

        if ($employee !== null) {
            self::assertAvailable($user, $employee);
        }

        self::write($user, $employee);

        if ($employee !== null && $user->contact_company_id && ! $employee->contact_company_id) {
            $employee->forceFill(['contact_company_id' => $user->contact_company_id])->save();
        }

        $action = $employee === null ? 'unlink employee' : 'link employee';
        self::audit($user, $action, $previousId, $nextId, $request);

        return [
            'changed' => true,
            'action' => $action,
            'previous_id' => $previousId,
            'employee_id' => $nextId,
        ];
    }

    public static function assertAvailable(User $user, Employee $employee): void
    {
        $takenByUser = User::query()
            ->where('employee_id', $employee->id)
            ->whereKeyNot($user->id)
            ->exists();

        $takenOnEmployee = $employee->user_id !== null && (int) $employee->user_id !== (int) $user->id;

        if ($takenByUser || $takenOnEmployee) {
            throw ValidationException::withMessages([
                'employee_uuid' => 'This employee is already connected to another user.',
                'employee_id' => 'This employee is already connected to another user.',
            ]);
        }
    }

    /**
     * Copy the employee name and job title only into blank signature fields.
     */
    public static function fillEmptySignature(User $user, Employee $employee): void
    {
        $name = trim($user->name);
        $title = trim((string) $user->job_title);

        if ($name === '') {
            $user->name = $employee->fullName();
        }

        if ($title === '') {
            $user->job_title = $employee->job_title;
        }
    }

    private static function write(User $user, ?Employee $employee): void
    {
        Employee::query()
            ->where('user_id', $user->id)
            ->when($employee, fn ($query) => $query->whereKeyNot($employee->id))
            ->update(['user_id' => null]);

        User::query()
            ->whereKey($user->id)
            ->update(['employee_id' => $employee?->id]);

        $user->employee_id = $employee?->id;
        $user->unsetRelation('employee');

        if ($employee === null) {
            return;
        }

        Employee::query()->whereKey($employee->id)->update(['user_id' => $user->id]);
        $employee->user_id = $user->id;
        $employee->unsetRelation('user');
    }

    private static function audit(User $user, string $action, ?int $previousId, ?int $nextId, ?Request $request): void
    {
        $actor = $request?->user();

        if (! $actor instanceof User) {
            return;
        }

        app(UserActivityLogger::class)->log(
            $actor,
            UserActivity::TYPE_RECORD_UPDATED,
            $action,
            $action === 'unlink employee'
                ? "{$user->name} is no longer linked to an employee record."
                : "{$user->name} is linked to an employee record.",
            $request,
            $user,
            [
                'previous_employee_id' => $previousId,
                'employee_id' => $nextId,
            ],
            'User management',
        );
    }
}
