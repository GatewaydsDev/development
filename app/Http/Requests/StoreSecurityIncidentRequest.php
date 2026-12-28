<?php

namespace App\Http\Requests;

use App\Models\SecurityIncidentReport;
use App\Support\SecurityManualAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSecurityIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SecurityIncidentReport::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::in(SecurityManualAccess::CATEGORIES)],
            'urgency' => ['required', Rule::in(SecurityManualAccess::URGENCIES)],
            'related_project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'description' => ['required', 'string', 'max:5000'],
        ];
    }
}
