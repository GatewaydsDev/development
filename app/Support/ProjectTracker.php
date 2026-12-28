<?php

namespace App\Support;

use App\Models\PricingClass;
use App\Models\Project;
use App\Models\ProjectControl;
use App\Models\ProjectCostItem;
use App\Models\User;
use Illuminate\Support\Str;

class ProjectTracker
{
    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributes(array $validated): array
    {
        $attributes = [];

        foreach ([
            'job_code',
            'award_status',
            'probability',
            'include_in_pipeline',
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
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            $value = $validated[$field];

            if (in_array($field, ['job_code', 'scope_summary', 'next_step', 'payment_billing_plan', 'lead_time_notes'], true)) {
                $value = is_string($value) ? trim($value) : $value;
                $value = $value === '' ? null : $value;
            }

            $attributes[$field] = $value;
        }

        if (($attributes['award_status'] ?? null) === null || $attributes['award_status'] === '') {
            unset($attributes['award_status']);
        }

        if (($attributes['bonding_required'] ?? null) === null || $attributes['bonding_required'] === '') {
            unset($attributes['bonding_required']);
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function sync(Project $project, array $validated, User $user): void
    {
        if (array_key_exists('cost_items', $validated)) {
            self::syncRows($project->costItems(), $validated['cost_items'], function (array $row): ?array {
                $amount = $row['amount'] ?? null;

                if ($amount === null || $amount === '') {
                    return null;
                }

                return [
                    'cost_category' => $row['cost_category'] ?? 'material',
                    'description' => trim((string) ($row['description'] ?? '')) ?: null,
                    'amount' => $amount,
                    'vendor_company_id' => $row['vendor_company_id'] ?? null,
                    'is_active' => array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true,
                ];
            });
        }

        if (array_key_exists('payment_milestones', $validated)) {
            self::syncRows($project->paymentMilestones(), $validated['payment_milestones'], function (array $row): ?array {
                $label = trim((string) ($row['label'] ?? ''));

                if ($label === '') {
                    return null;
                }

                return [
                    'direction' => $row['direction'] ?? 'receivable',
                    'label' => $label,
                    'percentage' => $row['percentage'] ?? null,
                    'amount' => $row['amount'] ?? null,
                    'expected_date' => $row['expected_date'] ?? null,
                    'paid_at' => $row['paid_at'] ?? null,
                ];
            });
        }

        if (array_key_exists('references', $validated)) {
            self::syncRows($project->references(), $validated['references'], function (array $row): ?array {
                $label = trim((string) ($row['label'] ?? ''));
                $url = trim((string) ($row['url_or_path'] ?? ''));

                if ($label === '' && $url === '') {
                    return null;
                }

                return [
                    'reference_type' => $row['reference_type'] ?? 'other',
                    'label' => $label !== '' ? $label : $url,
                    'url_or_path' => $url,
                ];
            });
        }

        foreach ($validated['status_updates'] ?? [] as $update) {
            $body = trim((string) ($update['body'] ?? ''));

            if ($body === '') {
                continue;
            }

            $project->statusUpdates()->create([
                'user_id' => $user->id,
                'update_type' => $update['update_type'] ?? 'note',
                'body' => $body,
                'recorded_at' => $update['recorded_at'] ?? now(),
            ]);
        }
    }

    public static function copyFromJob(Project $project, ProjectControl $job): void
    {
        $job->loadMissing('pricingClass');
        $pricingClassName = trim((string) ($job->pricingClass?->name ?: $job->pricing_class));
        $pricingClassId = $pricingClassName === ''
            ? null
            : PricingClass::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($pricingClassName)])
                ->value('id');

        $jobCode = filled($job->job_code) ? (string) $job->job_code : null;

        if ($jobCode !== null && Project::query()->where('job_code', $jobCode)->whereKeyNot($project->id)->exists()) {
            $jobCode = null;
        }

        [$leadMin, $leadMax] = self::leadWeeks((string) ($job->lead_time ?: $job->lead_time_raw));

        $project->fill([
            'job_code' => $jobCode,
            'lead_time_weeks_min' => $leadMin,
            'lead_time_weeks_max' => $leadMax,
            'award_status' => self::awardStatus((string) $job->award_status),
            'probability' => self::probability($job->probability),
            'include_in_pipeline' => $job->pipeline_status !== 'lost',
            'pricing_class_id' => $pricingClassId,
            'assembly_count' => $job->assembly_count,
            'scope_summary' => $job->scope_summary,
            'bid_quote_date' => $job->bid_date,
            'next_follow_up_date' => $job->next_follow_up_date,
            'next_step' => $job->next_step,
            'bonding_required' => self::bonding((string) $job->bonding_required),
            'customer_deposit_pct' => $job->deposit_percent,
            'payment_billing_plan' => $job->payment_plan,
            'lead_time_notes' => $job->lead_time ?: $job->lead_time_raw,
        ])->save();

        foreach ([
            'material' => $job->material_cost,
            'freight_handling' => $job->freight_cost,
            'labor_burden' => $job->labor_cost,
            'other_direct' => $job->other_cost,
        ] as $category => $amount) {
            if ($amount === null || $amount === '') {
                continue;
            }

            $project->costItems()->create([
                'cost_category' => $category,
                'amount' => $amount,
                'is_active' => true,
            ]);
        }

        if ($job->customer_payment_date) {
            $project->paymentMilestones()->create([
                'direction' => 'receivable',
                'label' => 'Customer payment',
                'expected_date' => $job->customer_payment_date,
            ]);
        }

        if ($job->material_payment_date) {
            $project->paymentMilestones()->create([
                'direction' => 'payable',
                'label' => 'Material payment',
                'expected_date' => $job->material_payment_date,
            ]);
        }

        foreach (self::urls($job->bid_document, $job->bid_source_urls, $job->next_step_urls) as $url) {
            $project->references()->create([
                'reference_type' => str_contains(mb_strtolower($url), 'mail.google.') ? 'email_thread' : 'other',
                'label' => Str::limit($url, 80, ''),
                'url_or_path' => $url,
            ]);
        }

        if (filled($job->status_note) && $project->created_by) {
            $project->statusUpdates()->create([
                'user_id' => $project->created_by,
                'update_type' => 'note',
                'body' => (string) $job->status_note,
                'recorded_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(Project $project): array
    {
        $project->loadMissing(['pricingClass', 'costItems.vendorCompany', 'paymentMilestones', 'references', 'statusUpdates.user:id,name', 'prices']);

        return [
            'job_code' => $project->job_code,
            'award_status' => $project->award_status ?: 'pending',
            'probability' => $project->probability,
            'include_in_pipeline' => (bool) $project->include_in_pipeline,
            'pricing_class_id' => $project->pricing_class_id,
            'assembly_count' => $project->assembly_count,
            'scope_summary' => $project->scope_summary,
            'bid_quote_date' => $project->bid_quote_date?->toDateString(),
            'next_follow_up_date' => $project->next_follow_up_date?->toDateString(),
            'next_step' => $project->next_step,
            'bonding_required' => $project->bonding_required ?: 'tbd',
            'customer_deposit_pct' => $project->customer_deposit_pct,
            'payment_billing_plan' => $project->payment_billing_plan,
            'lead_time_weeks_min' => $project->lead_time_weeks_min,
            'lead_time_weeks_max' => $project->lead_time_weeks_max,
            'lead_time_notes' => $project->lead_time_notes,
            'est_total_direct_cost' => $project->est_total_direct_cost,
            'est_gross_profit' => $project->est_gross_profit,
            'est_gross_margin_pct' => $project->est_gross_margin_pct,
            'deposit_required_amount' => $project->deposit_required_amount,
            'flags' => $project->flags,
            'cost_items' => $project->costItems->map(fn (ProjectCostItem $item): array => [
                'id' => $item->id,
                'cost_category' => $item->cost_category,
                'description' => $item->description,
                'amount' => $item->amount,
                'vendor_company_id' => $item->vendor_company_id,
                'is_active' => (bool) $item->is_active,
            ])->values()->all(),
            'payment_milestones' => $project->paymentMilestones->map(fn ($milestone): array => [
                'id' => $milestone->id,
                'direction' => $milestone->direction,
                'label' => $milestone->label,
                'percentage' => $milestone->percentage,
                'amount' => $milestone->amount,
                'expected_date' => $milestone->expected_date?->toDateString(),
                'paid_at' => $milestone->paid_at?->toDateString(),
            ])->values()->all(),
            'references' => $project->references->map(fn ($reference): array => [
                'id' => $reference->id,
                'reference_type' => $reference->reference_type,
                'label' => $reference->label,
                'url_or_path' => $reference->url_or_path,
            ])->values()->all(),
            'status_updates' => $project->statusUpdates->map(fn ($update): array => [
                'id' => $update->id,
                'update_type' => $update->update_type,
                'body' => $update->body,
                'recorded_at' => $update->recorded_at?->toDateTimeString(),
                'user_name' => $update->user?->name,
            ])->values()->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): ?array<string, mixed>  $map
     */
    private static function syncRows($relation, array $rows, callable $map): void
    {
        $kept = [];

        foreach ($rows as $row) {
            $attributes = $map($row);

            if ($attributes === null) {
                continue;
            }

            $id = $row['id'] ?? null;

            if ($id) {
                $relation->whereKey($id)->update($attributes);
                $kept[] = (int) $id;
            } else {
                $kept[] = $relation->create($attributes)->id;
            }
        }

        $relation->when(
            $kept !== [],
            fn ($query) => $query->whereNotIn('id', $kept),
        )->delete();
    }

    private static function awardStatus(string $value): string
    {
        $text = mb_strtolower($value);

        return match (true) {
            str_contains($text, 'not awarded') => 'not_awarded',
            str_contains($text, 'award') || str_contains($text, 'po') => 'awarded_po',
            str_contains($text, 'lost') => 'closed_lost',
            str_contains($text, 'hold') => 'on_hold',
            default => 'pending',
        };
    }

    private static function probability(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (preg_match('/\d+/', (string) $value, $match) !== 1) {
            return null;
        }

        return max(0, min(100, (int) $match[0]));
    }

    private static function bonding(string $value): string
    {
        $text = mb_strtolower(trim($value));

        return match (true) {
            str_starts_with($text, 'y') => 'yes',
            str_starts_with($text, 'n') => 'no',
            default => 'tbd',
        };
    }

    /**
     * @return list<string>
     */
    private static function leadWeeks(string $value): array
    {
        if (preg_match('/(\d+)\s*(?:-|–|to)\s*(\d+)/i', $value, $match) === 1) {
            return [(int) $match[1], (int) $match[2]];
        }

        if (preg_match('/(\d+)/', $value, $match) === 1) {
            return [(int) $match[1], (int) $match[1]];
        }

        return [null, null];
    }

    /**
     * @return list<string>
     */
    private static function urls(mixed ...$blobs): array
    {
        $urls = [];

        foreach ($blobs as $blob) {
            $text = is_array($blob) ? implode("\n", array_map(strval(...), $blob)) : (string) $blob;
            preg_match_all('#https?://[^\s,]+#i', $text, $matches);

            foreach ($matches[0] ?? [] as $url) {
                $urls[] = rtrim($url, '.,);');
            }
        }

        return array_values(array_unique($urls));
    }
}
