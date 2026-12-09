<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\OshaSectionAccess;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDailyOshaMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && OshaSectionAccess::canView($user);
    }

    protected function prepareForValidation(): void
    {
        DailyOshaMeetingRules::prepare($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return DailyOshaMeetingRules::definition($this, required: false);
    }
}
