<?php

namespace App\Http\Requests;

use App\Support\SecurityManualAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSecurityManualRequest extends FormRequest
{
    public function authorize(): bool
    {
        $manual = $this->route('securityManual');

        return $manual
            ? ($this->user()?->can('update', $manual) ?? false)
            : ($this->user()?->can('create', \App\Models\SecurityManual::class) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'version' => ['required', 'string', 'max:20'],
            'summary' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:50000'],
            'role_scope' => ['required', Rule::in(SecurityManualAccess::SCOPES)],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
