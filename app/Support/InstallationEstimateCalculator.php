<?php

namespace App\Support;

use App\Models\InstallationEstimateLine;
use App\Models\InstallationEstimatePackage;

class InstallationEstimateCalculator
{
    public const SECTIONS = [
        'labor',
        'equipment',
        'opening_prep',
        'hardware',
    ];

    public const STATUSES = [
        'draft',
        'review',
        'final',
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function lineSubtotal(string $section, array $payload): float
    {
        return match ($section) {
            'labor' => self::labor($payload),
            'equipment' => self::equipment($payload),
            'opening_prep' => self::openingPrep($payload),
            'hardware' => self::hardware($payload),
            default => 0.0,
        };
    }

    /**
     * @return array{
     *     labor: float,
     *     equipment: float,
     *     opening_prep: float,
     *     hardware: float,
     *     direct: float,
     *     contingency: float,
     *     overhead: float,
     *     grand: float
     * }
     */
    public static function packageTotals(InstallationEstimatePackage $package): array
    {
        $package->loadMissing('lines');

        $sections = [
            'labor' => 0.0,
            'equipment' => 0.0,
            'opening_prep' => 0.0,
            'hardware' => 0.0,
        ];

        foreach ($package->lines as $line) {
            if (! $line instanceof InstallationEstimateLine) {
                continue;
            }

            $section = (string) $line->section;
            if (! array_key_exists($section, $sections)) {
                continue;
            }

            $sections[$section] += (float) $line->subtotal;
        }

        foreach ($sections as $section => $amount) {
            $sections[$section] = self::money($amount);
        }

        $direct = self::money($sections['labor'] + $sections['equipment'] + $sections['opening_prep'] + $sections['hardware']);
        $contingency = $package->contingency_enabled
            ? self::money($direct * ((float) $package->contingency_percent / 100))
            : 0.0;
        $overhead = $package->overhead_enabled
            ? self::money(($direct + $contingency) * ((float) $package->overhead_percent / 100))
            : 0.0;

        return [
            ...$sections,
            'direct' => $direct,
            'contingency' => $contingency,
            'overhead' => $overhead,
            'grand' => self::money($direct + $contingency + $overhead),
        ];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'review' => 'Review',
            'final' => 'Final',
            default => 'Draft',
        };
    }

    public static function sectionLabel(string $section): string
    {
        return match ($section) {
            'equipment' => 'Equipment',
            'opening_prep' => 'Existing Opening Preparation',
            'hardware' => 'Hardware Installation',
            default => 'Labor',
        };
    }

    public static function rateTypeLabel(?string $rateType, ?string $customRateType = null): string
    {
        if ($rateType === 'custom') {
            return filled($customRateType) ? (string) $customRateType : 'Custom';
        }

        return match ($rateType) {
            'half_day' => 'Half day',
            'daily' => 'Daily',
            'overtime' => 'Overtime',
            'day_off' => 'Day off',
            'union' => 'Union',
            default => 'Hourly',
        };
    }

    public static function laborQuantityLabel(?string $rateType): string
    {
        return match ($rateType) {
            'half_day' => 'Half days',
            'daily', 'union', 'day_off' => 'Days',
            default => 'Hours',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function labor(array $payload): float
    {
        $qty = self::number($payload['qty'] ?? 0);
        $hours = self::number($payload['hours'] ?? 0);
        $rate = self::number($payload['hourly_rate'] ?? 0);
        $burden = self::number($payload['burden_percent'] ?? 0);

        return self::money($qty * $hours * $rate * (1 + ($burden / 100)));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function equipment(array $payload): float
    {
        $qty = self::number($payload['qty'] ?? 0);
        $duration = self::number($payload['duration'] ?? 0);
        $rate = self::number($payload['rate'] ?? 0);
        $fee = self::number($payload['delivery_fee'] ?? 0);

        return self::money(($qty * $duration * $rate) + $fee);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function openingPrep(array $payload): float
    {
        $qty = self::number($payload['qty'] ?? 0);
        $unitCost = self::number($payload['unit_cost'] ?? 0);
        $laborHours = self::number($payload['labor_hours'] ?? 0);
        $laborRate = self::number($payload['labor_rate'] ?? 0);
        $material = self::number($payload['material_cost'] ?? 0);
        $work = $laborHours > 0
            ? $laborHours * $laborRate
            : $qty * $unitCost;

        return self::money($work + $material);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function hardware(array $payload): float
    {
        $qty = self::number($payload['qty'] ?? 0);
        $time = self::number($payload['time_per_unit'] ?? 0);
        $unit = (string) ($payload['time_unit'] ?? 'minutes');
        $hours = $unit === 'hours' ? $time : $time / 60;
        $rate = self::number($payload['labor_rate'] ?? 0);

        return self::money($qty * $hours * $rate);
    }

    public static function number(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace([',', '$', '%', ' '], '', $value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function money(float $value): float
    {
        return round($value, 2);
    }
}
