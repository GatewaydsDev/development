<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\User;
use App\Support\UserEmployeeLink;
use Illuminate\Console\Command;

class MatchUserEmployees extends Command
{
    protected $signature = 'users:match-employees {--apply : Link unique email matches. Name matches stay listed for review.}';

    protected $description = 'List possible user and employee matches by email or name. Nothing is linked unless --apply is passed, and then only a unique email match is linked.';

    public function handle(): int
    {
        $users = User::query()
            ->whereNull('employee_id')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'job_title', 'employee_id']);

        $employees = Employee::query()
            ->whereNull('user_id')
            ->whereNotIn('id', User::query()->whereNotNull('employee_id')->select('employee_id'))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'uuid', 'first_name', 'last_name', 'email', 'job_title', 'user_id']);

        $emailMatches = [];
        $nameMatches = [];

        foreach ($users as $user) {
            $email = $this->normalize($user->email);
            $name = $this->normalize($user->name);

            if ($email !== '') {
                $byEmail = $employees->filter(fn (Employee $employee): bool => $this->normalize($employee->email) === $email)->values();

                if ($byEmail->count() === 1 && $users->filter(fn (User $candidate): bool => $this->normalize($candidate->email) === $email)->count() === 1) {
                    $emailMatches[] = [$user, $byEmail->first()];

                    continue;
                }
            }

            if ($name === '') {
                continue;
            }

            $byName = $employees->filter(fn (Employee $employee): bool => $this->normalize($employee->fullName()) === $name)->values();
            $usersWithName = $users->filter(fn (User $candidate): bool => $this->normalize($candidate->name) === $name);

            if ($byName->count() === 1 && $usersWithName->count() === 1) {
                $nameMatches[] = [$user, $byName->first()];
            }
        }

        $this->table(
            ['Match', 'User', 'User email', 'Employee', 'Employee email', 'Action'],
            collect($emailMatches)->map(fn (array $pair): array => $this->row('Email', $pair[0], $pair[1], $this->option('apply') ? 'Will link' : 'Review'))
                ->concat(collect($nameMatches)->map(fn (array $pair): array => $this->row('Name', $pair[0], $pair[1], 'Review only')))
                ->all(),
        );

        $this->info(count($emailMatches).' unique email match'.(count($emailMatches) === 1 ? '' : 'es').'.');
        $this->info(count($nameMatches).' unique name match'.(count($nameMatches) === 1 ? '' : 'es').' listed for review.');

        if (! $this->option('apply')) {
            $this->comment('Dry run only. Pass --apply to link the unique email matches. Name matches are never linked by this command.');

            return self::SUCCESS;
        }

        $linked = 0;

        foreach ($emailMatches as [$user, $employee]) {
            $user->refresh();
            $employee->refresh();

            if ($user->employee_id !== null || $employee->user_id !== null) {
                $this->warn("Skipped {$user->email} because one side was linked after the list was built.");

                continue;
            }

            UserEmployeeLink::sync($user, $employee);
            $linked++;
        }

        $this->info("Linked {$linked} unique email match".($linked === 1 ? '' : 'es').'.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function row(string $kind, User $user, Employee $employee, string $action): array
    {
        return [
            $kind,
            $user->name,
            $user->email,
            $employee->fullName(),
            (string) $employee->email,
            $action,
        ];
    }

    private function normalize(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
