<?php

namespace App\Http\Requests\ContactDirectory;

use App\Http\Requests\ContactDirectory\Concerns\ValidatesContactMethods;
use App\Models\ContactDirectory\ContactType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactDirectoryContactRequest extends FormRequest
{
    use ValidatesContactMethods;

    public function authorize(): bool
    {
        return $this->user()->hasPermission('manage-contacts-directory');
    }

    public function rules(): array
    {
        return [
            'company_id' => ['nullable', 'integer', 'exists:contact_companies,id'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'contact_type' => ['required', 'string', 'max:60', Rule::exists(ContactType::class, 'slug')],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'offerings' => ['nullable', 'array', 'max:50'],
            'offerings.*.kind' => ['required', 'string', Rule::in(['product', 'service', 'other'])],
            'offerings.*.name' => ['required', 'string', 'max:255'],
            'owner_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            ...$this->contactMethodRules(),
        ];
    }
}
