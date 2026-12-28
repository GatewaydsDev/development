<?php

namespace App\Http\Requests\ContactDirectory;

use App\Http\Requests\ContactDirectory\Concerns\ValidatesContactMethods;
use App\Models\ContactDirectory\CompanyAddress;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\NdaAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;

class StoreContactCompanyRequest extends FormRequest
{
    use ValidatesContactMethods {
        prepareForValidation as prepareContactMethods;
        withValidator as validateContactMethods;
    }

    protected function contactMethodOwnerLabel(): string
    {
        return 'company';
    }

    public function authorize(): bool
    {
        return $this->user()->hasPermission('manage-contacts-directory');
    }

    protected function prepareForValidation(): void
    {
        $this->prepareContactMethods();
        NdaAccess::prepare($this);

        if (is_string($this->input('notes'))) {
            $this->merge(['notes' => app(EmailTemplateRenderer::class)->sanitize($this->input('notes'))]);
        }

        $company = $this->route('company');
        $isParent = $company instanceof ContactCompany && $company->company_type === 'parent';
        $isClient = ! $isParent && $this->boolean('is_client');
        $this->merge([
            'is_client' => $isClient,
            'company_type' => $isParent ? 'parent' : ($isClient ? 'client' : 'internal'),
            'client_portal_enabled' => $isClient && $this->boolean('client_portal_enabled', true),
        ]);

        if (! is_array($this->input('addresses'))) {
            return;
        }

        // Rows left completely blank are dropped instead of saved as empty addresses.
        $this->merge(['addresses' => collect($this->input('addresses'))
            ->filter(fn ($row): bool => is_array($row) && (trim((string) ($row['name'] ?? '')) !== '' || collect(CompanyAddress::FIELDS)->contains(fn (string $field): bool => trim((string) ($row[$field] ?? '')) !== '')))
            ->values()
            ->all()]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'addresses' => ['nullable', 'array', 'max:20'],
            'addresses.*.id' => ['prohibited'],
            'addresses.*.name' => ['nullable', 'string', 'max:255'],
            'addresses.*.address_type_id' => ['nullable', 'integer', Rule::exists('contact_address_types', 'id')],
            'addresses.*.is_headquarters' => ['nullable', 'boolean'],
            ...collect(CompanyAddress::FIELDS)->mapWithKeys(fn (string $field): array => ["addresses.*.{$field}" => ['nullable', 'string', 'max:255']])->all(),
            'addresses.*.postal_code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9-]*$/'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'is_client' => ['nullable', 'boolean'],
            'company_type' => ['nullable', 'in:internal,client,parent'],
            'client_portal_enabled' => ['nullable', 'boolean'],
            'portal_users' => ['nullable', 'array', 'max:50'],
            'portal_users.*.uuid' => ['nullable', 'uuid'],
            'portal_users.*.employee_uuid' => ['required', 'uuid'],
            'portal_users.*.name' => ['nullable', 'string', 'max:255'],
            'portal_users.*.email' => ['required', 'email', 'max:255'],
            'portal_users.*.level_id' => ['required', 'integer', Rule::exists('user_levels', 'id')],
            'portal_users.*.password' => ['nullable', 'confirmed', Rules\Password::defaults()],
            'portal_users.*.is_master' => ['sometimes', 'boolean'],
            'portal_users.*.permission_overrides' => ['sometimes', 'array'],
            'portal_users.*.permission_overrides.*' => ['nullable', 'boolean'],
            'portal_users.*.mobile_permission_overrides' => ['sometimes', 'array'],
            'portal_users.*.mobile_permission_overrides.*' => ['nullable', 'boolean'],
            ...NdaAccess::rules(),
            ...$this->contactMethodRules(),
            'phone_numbers.*.id' => ['prohibited'],
            'email_addresses.*.id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'portal_users.*.employee_uuid' => 'employee',
            'portal_users.*.email' => 'username',
            'portal_users.*.level_id' => 'employee level',
            'portal_users.*.password' => 'password',
            'portal_users.*.password_confirmation' => 'password confirmation',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'portal_users.*.employee_uuid.required' => 'Select an employee.',
            'portal_users.*.email.required' => 'Enter a username.',
            'portal_users.*.email.email' => 'Enter a valid username email.',
            'portal_users.*.level_id.required' => 'Select an employee level.',
            'portal_users.*.password.min' => 'The password must be at least 12 characters.',
            'portal_users.*.password.mixed' => 'The password must include uppercase and lowercase letters.',
            'portal_users.*.password.letters' => 'The password must include letters.',
            'portal_users.*.password.numbers' => 'The password must include a number.',
            'portal_users.*.password.symbols' => 'The password must include a symbol.',
            'portal_users.*.password.confirmed' => 'The password confirmation does not match.',
        ];
    }

    public function withValidator($validator): void
    {
        $this->validateContactMethods($validator);

        $validator->after(function ($validator): void {
            foreach ($this->input('portal_users', []) as $index => $row) {
                if (! is_array($row) || filled($row['uuid'] ?? null)) {
                    continue;
                }

                $employeeUuid = trim((string) ($row['employee_uuid'] ?? ''));
                $employeeHasLogin = $employeeUuid !== ''
                    && Employee::query()->where('uuid', $employeeUuid)->whereNotNull('user_id')->exists();

                if ($employeeHasLogin) {
                    continue;
                }

                if (blank($row['password'] ?? null)) {
                    $validator->errors()->add("portal_users.{$index}.password", 'Enter a password for this employee.');
                }
            }
        });
    }
}
