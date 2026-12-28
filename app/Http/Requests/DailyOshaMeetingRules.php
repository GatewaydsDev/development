<?php

namespace App\Http\Requests;

use App\Models\Employee;
use App\Models\OshaSection;
use App\Models\User;
use App\Support\EmployeeAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DailyOshaMeetingRules
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(FormRequest $request, bool $required): array
    {
        $presence = $required ? 'required' : 'sometimes';

        return [
            'meeting_date' => [$presence, 'date'],
            'meeting_time' => ['nullable', 'date_format:H:i'],
            'project_id' => [$presence, 'integer', 'exists:projects,id'],
            'foreman_id' => [$presence, 'integer', 'exists:users,id'],
            'osha_section_id' => [$presence, 'integer', Rule::exists('osha_sections', 'id')->whereNull('deleted_at')],
            'installation_type' => [
                'nullable',
                'string',
                Rule::in(OshaSection::INSTALLATION_TYPES),
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $sectionId = $request->input('osha_section_id')
                        ?? $request->route('dailyOshaMeeting')?->osha_section_id;
                    $section = OshaSection::query()->find($sectionId);
                    $types = $section?->installation_types ?? [];

                    if ($types !== [] && ! in_array($value, $types, true)) {
                        $fail('Choose an installation type this safety topic covers.');
                    }
                },
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attendees' => [$presence, 'array', 'min:1'],
            'attendees.*.id' => ['nullable', 'integer'],
            'attendees.*.employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'attendees.*.employee_name' => ['required', 'string', 'max:255'],
            'attendees.*.signature_data' => ['required', 'string', 'max:2000000'],
            'attendees.*.signed_at' => ['nullable', 'date'],
        ];
    }

    public static function prepare(FormRequest $request): void
    {
        $user = $request->user();
        $merge = [];

        if ($user instanceof User && EmployeeAccess::isForeman($user)) {
            $merge['foreman_id'] = $user->id;
        }

        foreach (['meeting_time', 'installation_type', 'notes'] as $key) {
            if ($request->exists($key) && $request->input($key) === '') {
                $merge[$key] = null;
            }
        }

        if ($request->exists('attendees') && is_array($request->input('attendees'))) {
            $merge['attendees'] = array_map(function (mixed $row): mixed {
                if (! is_array($row)) {
                    return $row;
                }

                $row['employee_name'] = trim((string) ($row['employee_name'] ?? ''));

                if (! array_key_exists('employee_id', $row) || $row['employee_id'] === '' || $row['employee_id'] === null) {
                    $row['employee_id'] = null;
                }

                if (($row['employee_name'] ?? '') === '' && ! empty($row['employee_id'])) {
                    $employee = Employee::query()->find($row['employee_id']);
                    $row['employee_name'] = $employee instanceof Employee ? $employee->fullName() : '';
                }

                return $row;
            }, $request->input('attendees'));
        }

        if ($merge !== []) {
            $request->merge($merge);
        }
    }
}
