<?php

namespace App\Support;

use App\Models\EmployeePayRate;
use App\Models\InstallationEstimatePackage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Validation\Rule;

class InstallationEstimateSync
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'installation_estimate_packages' => ['sometimes', 'array'],
            'installation_estimate_packages.*.uuid' => ['nullable', 'string', 'max:36'],
            'installation_estimate_packages.*.name' => ['required', 'string', 'max:255'],
            'installation_estimate_packages.*.status' => ['required', Rule::in(InstallationEstimateCalculator::STATUSES)],
            'installation_estimate_packages.*.notes' => ['nullable', 'string', 'max:5000'],
            'installation_estimate_packages.*.contingency_enabled' => ['sometimes', 'boolean'],
            'installation_estimate_packages.*.contingency_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'installation_estimate_packages.*.overhead_enabled' => ['sometimes', 'boolean'],
            'installation_estimate_packages.*.overhead_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'installation_estimate_packages.*.lines' => ['sometimes', 'array'],
            'installation_estimate_packages.*.lines.*.uuid' => ['nullable', 'string', 'max:36'],
            'installation_estimate_packages.*.lines.*.section' => ['required', Rule::in(InstallationEstimateCalculator::SECTIONS)],
            'installation_estimate_packages.*.lines.*.payload' => ['required', 'array'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $packages
     */
    public static function sync(Project $project, array $packages, ?User $user): void
    {
        $keptPackageIds = [];

        foreach (array_values($packages) as $packageData) {
            $package = self::findPackage($project, $packageData['uuid'] ?? null);
            $attributes = [
                'name' => trim((string) $packageData['name']),
                'status' => (string) $packageData['status'],
                'notes' => filled($packageData['notes'] ?? null) ? (string) $packageData['notes'] : null,
                'contingency_enabled' => (bool) ($packageData['contingency_enabled'] ?? false),
                'contingency_percent' => self::unmaskNumber($packageData['contingency_percent'] ?? 0),
                'overhead_enabled' => (bool) ($packageData['overhead_enabled'] ?? false),
                'overhead_percent' => self::unmaskNumber($packageData['overhead_percent'] ?? 0),
                'updated_by' => $user?->id,
            ];

            if ($package) {
                $package->update($attributes);
            } else {
                $package = $project->installationEstimatePackages()->create([
                    ...$attributes,
                    'created_by' => $user?->id,
                ]);
            }

            $keptPackageIds[] = $package->id;
            self::syncLines($package, is_array($packageData['lines'] ?? null) ? $packageData['lines'] : []);
        }

        $project->installationEstimatePackages()
            ->when($keptPackageIds !== [], fn ($query) => $query->whereNotIn('id', $keptPackageIds))
            ->get()
            ->each
            ->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private static function syncLines(InstallationEstimatePackage $package, array $lines): void
    {
        $keptLineIds = [];

        foreach (array_values($lines) as $index => $lineData) {
            $section = (string) ($lineData['section'] ?? '');
            $payload = self::normalizedPayload($section, self::unmaskPayload(is_array($lineData['payload'] ?? null) ? $lineData['payload'] : []));
            $line = self::findLine($package, $lineData['uuid'] ?? null);
            $attributes = [
                'section' => $section,
                'sort_order' => $index + 1,
                'payload' => $payload,
                'subtotal' => InstallationEstimateCalculator::lineSubtotal($section, $payload),
            ];

            if ($line) {
                $line->update($attributes);
            } else {
                $line = $package->lines()->create($attributes);
            }

            $keptLineIds[] = $line->id;
        }

        $package->lines()
            ->when($keptLineIds !== [], fn ($query) => $query->whereNotIn('id', $keptLineIds))
            ->get()
            ->each
            ->delete();
    }

    private static function findPackage(Project $project, mixed $uuid): ?InstallationEstimatePackage
    {
        $uuid = trim((string) $uuid);

        if ($uuid === '' || str_starts_with($uuid, 'new-')) {
            return null;
        }

        return $project->installationEstimatePackages()->where('uuid', $uuid)->first();
    }

    private static function findLine(InstallationEstimatePackage $package, mixed $uuid): mixed
    {
        $uuid = trim((string) $uuid);

        if ($uuid === '' || str_starts_with($uuid, 'new-')) {
            return null;
        }

        return $package->lines()->where('uuid', $uuid)->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function unmaskPayload(array $payload): array
    {
        foreach (['qty', 'hours', 'hourly_rate', 'burden_percent', 'duration', 'rate', 'delivery_fee', 'unit_cost', 'labor_hours', 'labor_rate', 'material_cost', 'time_per_unit'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = self::unmaskNumber($payload[$key]);
            }
        }

        return $payload;
    }

    private static function unmaskNumber(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return str_replace([',', '$', '%', ' '], '', $value);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function normalizedPayload(string $section, array $payload): array
    {
        if ($section === 'labor' && ($payload['rate_type'] ?? null) === '') {
            $payload['rate_type'] = null;
        }

        $rules = match ($section) {
            'labor' => [
                'role' => ['required', 'string', 'max:255'],
                'rate_type' => ['nullable', 'string', Rule::in([
                    EmployeePayRate::RATE_HOURLY,
                    EmployeePayRate::RATE_HALF_DAY,
                    EmployeePayRate::RATE_DAILY,
                    EmployeePayRate::RATE_OVERTIME,
                    EmployeePayRate::RATE_DAY_OFF,
                    EmployeePayRate::RATE_UNION,
                    EmployeePayRate::RATE_CUSTOM,
                ])],
                'custom_rate_type' => ['nullable', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'hours' => ['required', 'numeric', 'min:0'],
                'hourly_rate' => ['required', 'numeric', 'min:0'],
                'burden_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            ],
            'equipment' => [
                'item' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'duration' => ['required', 'numeric', 'min:0'],
                'duration_unit' => ['nullable', Rule::in(['days', 'hours'])],
                'rate' => ['required', 'numeric', 'min:0'],
                'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            ],
            'opening_prep' => [
                'opening_tag' => ['required', 'string', 'max:255'],
                'prep_task' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'unit_cost' => ['nullable', 'numeric', 'min:0'],
                'labor_hours' => ['nullable', 'numeric', 'min:0'],
                'labor_rate' => ['nullable', 'numeric', 'min:0'],
                'material_cost' => ['nullable', 'numeric', 'min:0'],
            ],
            default => [
                'opening_tag' => ['nullable', 'string', 'max:255'],
                'hardware_set' => ['nullable', 'string', 'max:255'],
                'description' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'time_per_unit' => ['required', 'numeric', 'min:0'],
                'time_unit' => ['nullable', Rule::in(['minutes', 'hours'])],
                'labor_rate' => ['required', 'numeric', 'min:0'],
            ],
        };

        return validator($payload, $rules)->validate();
    }
}
