<?php

namespace App\Http\Requests\Admin;

use App\Models\UserLevel;
use App\Support\UserScopeGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('create-users');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_scope' => ['nullable', 'in:system,internal,client'],
            'company_id' => ['nullable', 'integer'],
            'level_id' => ['required', 'integer'],
            'additional_level_ids' => ['sometimes', 'array'],
            'client_company_uuid' => ['nullable', 'string'],
            'client_company_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('level_id')) {
                return;
            }

            $level = UserLevel::query()->find((int) $this->input('level_id'));

            if (! $level) {
                return;
            }

            try {
                UserScopeGuard::assert($level, $this->all());
                UserScopeGuard::assertAdditionalLevels($level, $this->all());
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        });
    }
}
