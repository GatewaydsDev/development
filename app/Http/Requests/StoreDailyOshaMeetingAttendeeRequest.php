<?php

namespace App\Http\Requests;

use App\Models\Employee;
use App\Models\User;
use App\Support\OshaSectionAccess;
use Illuminate\Foundation\Http\FormRequest;

class StoreDailyOshaMeetingAttendeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && OshaSectionAccess::canView($user);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('employee_id') === '') {
            $this->merge(['employee_id' => null]);
        }

        $name = trim((string) $this->input('employee_name', ''));

        if ($name === '' && $this->filled('employee_id')) {
            $employee = Employee::query()->find($this->input('employee_id'));
            $name = $employee instanceof Employee ? $employee->fullName() : '';
        }

        $this->merge([
            'employee_name' => $name,
            'signed_at' => $this->input('signed_at') === '' ? null : $this->input('signed_at'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'employee_name' => ['required', 'string', 'max:255'],
            'signature_data' => ['required', 'string', 'max:2000000'],
            'signed_at' => ['nullable', 'date'],
        ];
    }
}
