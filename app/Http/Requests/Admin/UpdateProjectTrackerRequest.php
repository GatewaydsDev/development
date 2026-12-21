<?php

namespace App\Http\Requests\Admin;

use App\Models\Company;
use App\Models\PricingClass;
use App\Models\ProjectCostItem;
use App\Models\ProjectPaymentMilestone;
use App\Models\ProjectReference;
use App\Models\ProjectStatusUpdate;
use App\Support\ProjectAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectTrackerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ProjectAccess::canUpdate($this->user());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::normalized($this->all()));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalized(array $input): array
    {
        foreach ([
            'job_code',
            'award_status',
            'probability',
            'pricing_class_id',
            'assembly_count',
            'scope_summary',
            'bid_quote_date',
            'next_follow_up_date',
            'next_step',
            'bonding_required',
            'customer_deposit_pct',
            'payment_billing_plan',
            'lead_time_weeks_min',
            'lead_time_weeks_max',
            'lead_time_notes',
        ] as $field) {
            if (array_key_exists($field, $input) && $input[$field] === '') {
                $input[$field] = null;
            }
        }

        foreach (['cost_items', 'payment_milestones', 'references'] as $group) {
            if (! isset($input[$group]) || ! is_array($input[$group])) {
                continue;
            }

            $input[$group] = array_map(function (mixed $row): mixed {
                if (! is_array($row)) {
                    return $row;
                }

                foreach (['id', 'vendor_company_id', 'amount', 'percentage', 'expected_date', 'paid_at', 'description', 'label', 'url_or_path'] as $field) {
                    if (array_key_exists($field, $row) && $row[$field] === '') {
                        $row[$field] = null;
                    }
                }

                return $row;
            }, $input[$group]);
        }

        return $input;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $projectId = $this->route('project')?->id;

        return [
            'job_code' => ['nullable', 'string', 'max:40', Rule::unique('projects', 'job_code')->ignore($projectId)],
            'award_status' => ['nullable', 'string', Rule::in(['pending', 'not_awarded', 'awarded_po', 'closed_lost', 'on_hold'])],
            'probability' => ['nullable', 'integer', 'min:0', 'max:100'],
            'include_in_pipeline' => ['sometimes', 'boolean'],
            'pricing_class_id' => ['nullable', 'integer', Rule::exists(PricingClass::class, 'id')],
            'assembly_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'scope_summary' => ['nullable', 'string', 'max:65000'],
            'bid_quote_date' => ['nullable', 'date'],
            'next_follow_up_date' => ['nullable', 'date'],
            'next_step' => ['nullable', 'string', 'max:65000'],
            'bonding_required' => ['nullable', 'string', Rule::in(['yes', 'no', 'tbd'])],
            'customer_deposit_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_billing_plan' => ['nullable', 'string', 'max:65000'],
            'lead_time_weeks_min' => ['nullable', 'integer', 'min:0', 'max:520'],
            'lead_time_weeks_max' => ['nullable', 'integer', 'min:0', 'max:520'],
            'lead_time_notes' => ['nullable', 'string', 'max:255'],
            'cost_items' => ['sometimes', 'array'],
            'cost_items.*.id' => ['nullable', 'integer'],
            'cost_items.*.cost_category' => ['required_with:cost_items.*.amount', 'string', Rule::in(ProjectCostItem::CATEGORIES)],
            'cost_items.*.description' => ['nullable', 'string', 'max:255'],
            'cost_items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'cost_items.*.vendor_company_id' => ['nullable', 'integer', Rule::exists(Company::class, 'id')],
            'cost_items.*.is_active' => ['sometimes', 'boolean'],
            'payment_milestones' => ['sometimes', 'array'],
            'payment_milestones.*.id' => ['nullable', 'integer'],
            'payment_milestones.*.direction' => ['required_with:payment_milestones.*.label', 'string', Rule::in(ProjectPaymentMilestone::DIRECTIONS)],
            'payment_milestones.*.label' => ['nullable', 'string', 'max:255'],
            'payment_milestones.*.percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_milestones.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'payment_milestones.*.expected_date' => ['nullable', 'date'],
            'payment_milestones.*.paid_at' => ['nullable', 'date'],
            'references' => ['sometimes', 'array'],
            'references.*.id' => ['nullable', 'integer'],
            'references.*.reference_type' => ['required_with:references.*.label', 'string', Rule::in(ProjectReference::TYPES)],
            'references.*.label' => ['nullable', 'string', 'max:255'],
            'references.*.url_or_path' => ['nullable', 'string', 'max:2000'],
            'status_updates' => ['sometimes', 'array'],
            'status_updates.*.update_type' => ['required_with:status_updates.*.body', 'string', Rule::in(ProjectStatusUpdate::TYPES)],
            'status_updates.*.body' => ['nullable', 'string', 'max:65000'],
            'status_updates.*.recorded_at' => ['nullable', 'date'],
        ];
    }
}
