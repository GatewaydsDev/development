<?php

namespace App\Services\Documents;

use App\Models\TakeoffExtractedItem;

class DoorScheduleInventory
{
    /**
     * One scheduled row is one opening. A pair is still one opening and two leaves.
     * A coiling door is one assembly and is not counted as hinged leaves.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function classify(array $item, ?string $lockedAssembly = null): array
    {
        $item['field_origins'] = $item['field_origins'] ?? [];
        $item['opening_width'] = ($item['opening_width'] ?? null) ?: ($item['width'] ?? null);
        $item['door_material'] = ($item['door_material'] ?? null) ?: ($item['material'] ?? null);
        $item['active_leaf_width'] = ($item['active_leaf_width'] ?? null) ?: $this->dimensionText($item['active_leaf'] ?? null);
        $item['inactive_leaf_width'] = ($item['inactive_leaf_width'] ?? null) ?: $this->dimensionText($item['inactive_leaf'] ?? null);

        $split = $this->splitPair((string) ($item['opening_width'] ?? ''));

        if ($split !== null && ! $item['active_leaf_width'] && ! $item['inactive_leaf_width']) {
            $item['active_leaf_width'] = $split[0];
            $item['inactive_leaf_width'] = $split[1];
            $item['opening_width'] = $this->fromInches($this->inches($split[0]) + $this->inches($split[1]));
            $item['field_origins']['opening_width'] = 'inferred';
        }

        $text = strtolower(implode(' ', array_filter([
            $item['door_type'] ?? null,
            $item['comments'] ?? null,
            $item['source_text'] ?? null,
            implode(' ', $item['specialty'] ?? []),
        ])));
        $coiling = preg_match('/\b(coiling|rolling steel|rolling shutter|overhead door)\b/i', $text) === 1;
        $pair = $item['inactive_leaf_width']
            || preg_match('/\b(pair|double|dbl|pr|two leaves|2 leaves)\b/i', $text) === 1;
        $window = $this->isWindow($item);

        if ($lockedAssembly !== null) {
            $assembly = $lockedAssembly;
            $basis = 'verified';
        } elseif ($window) {
            $assembly = 'window';
            $basis = 'explicit';
        } elseif ($coiling) {
            $assembly = 'coiling';
            $basis = 'explicit';
        } elseif ($pair) {
            $assembly = 'double';
            $basis = $item['inactive_leaf_width'] || preg_match('/\b(pair|double|dbl|pr|two leaves|2 leaves)\b/i', (string) ($item['source_text'] ?? '')) ? 'explicit' : 'inferred';
        } elseif (filled($item['door_number']) || filled($item['asset_id'])) {
            $assembly = 'single';
            $basis = 'inferred';
        } else {
            $assembly = 'unknown';
            $basis = 'missing';
        }

        $leaves = match ($assembly) {
            'double' => 2,
            'single' => 1,
            default => null,
        };

        $active = $this->inches($item['active_leaf_width'] ?? null);
        $inactive = $this->inches($item['inactive_leaf_width'] ?? null);
        $opening = $this->inches($item['opening_width'] ?? null);
        $widthDiscrepancy = $active !== null && $inactive !== null && $opening !== null
            && abs(($active + $inactive) - $opening) > 0.5;

        $missing = [];

        foreach ([
            'door_number' => 'Opening number',
            'door_type' => 'Door type',
            'opening_width' => 'Total opening width',
            'height' => 'Height',
        ] as $field => $label) {
            if (! filled($item[$field] ?? null)) {
                $missing[] = $label;
            }
        }

        if ($assembly === 'double' && ! filled($item['inactive_leaf_width'])) {
            $missing[] = 'Inactive leaf width';
        }

        if ($assembly === 'unknown') {
            $missing[] = 'Single or double leaf';
        }

        $review = $missing !== [] || $widthDiscrepancy || ($basis === 'inferred' && $lockedAssembly === null);

        if ($review && ($item['verification_status'] ?? '') !== 'verified') {
            $item['verification_status'] = 'needs_review';
        }

        $origins = $item['field_origins'] ?? [];
        $origins['assembly'] = $basis === 'verified' ? 'verified' : ($basis === 'explicit' ? 'explicit' : ($basis === 'inferred' ? 'inferred' : 'missing'));

        if (filled($item['opening_width']) && ! isset($origins['opening_width'])) {
            $origins['opening_width'] = $origins['width'] ?? 'explicit';
        }

        return [
            ...$item,
            'assembly' => $assembly,
            'leaf_count' => $leaves,
            'width_discrepancy' => $widthDiscrepancy,
            'missing_fields' => $missing,
            'field_origins' => $origins,
        ];
    }

    /**
     * @param  iterable<int, TakeoffExtractedItem|array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function summarize(iterable $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $row = $item instanceof TakeoffExtractedItem ? $item->toArray() : $item;

            if (! ($row['counted'] ?? false)) {
                continue;
            }

            $rows[] = $row;
        }

        $single = 0;
        $double = 0;
        $coiling = 0;
        $windows = 0;
        $unknown = 0;
        $leaves = 0;
        $buckets = [
            'stainless_steel' => 0,
            'hollow_metal' => 0,
            'aluminum' => 0,
            'blast' => 0,
            'watertight' => 0,
            'fire_rated' => 0,
            'coiling' => 0,
            'other_specialty' => 0,
        ];
        $materialGroups = [];
        $manufacturerGroups = [];
        $incomplete = [];
        $trace = [];
        $notes = [];

        foreach ($rows as $row) {
            $assembly = $row['assembly'] ?? 'unknown';
            $leafCount = $row['leaf_count'] ?? null;
            $isWindow = $assembly === 'window' || preg_match('/^windows?$/i', (string) ($row['door_type'] ?? '')) === 1;

            if ($isWindow) {
                $windows++;
            } else {
                match ($assembly) {
                    'single' => $single++,
                    'double' => $double++,
                    'coiling' => $coiling++,
                    default => $unknown++,
                };

                if ($leafCount !== null) {
                    $leaves += (int) $leafCount;
                }
            }

            foreach ($this->buckets($row) as $bucket) {
                $buckets[$bucket]++;
            }

            $material = ($row['door_material'] ?? null) ?: (($row['material'] ?? null) ?: 'Not shown');
            $type = ($row['door_type'] ?? null) ?: 'Not shown';
            $materialKey = $material.' · '.$type;
            $materialGroups[$materialKey] ??= ['material' => $material, 'type' => $type, 'openings' => 0, 'leaves' => 0, 'rows' => []];
            $materialGroups[$materialKey]['openings']++;
            $materialGroups[$materialKey]['leaves'] += (int) ($leafCount ?? 0);
            $materialGroups[$materialKey]['rows'][] = $this->trace($row, $assembly, $leafCount);

            $manufacturer = ($row['manufacturer'] ?? null) ?: 'Not shown';
            $manufacturerGroups[$manufacturer] ??= ['manufacturer' => $manufacturer, 'openings' => 0, 'rows' => []];
            $manufacturerGroups[$manufacturer]['openings']++;
            $manufacturerGroups[$manufacturer]['rows'][] = $this->trace($row, $assembly, $leafCount);

            if (($row['missing_fields'] ?? []) !== []) {
                $incomplete[] = [
                    'id' => $row['id'] ?? null,
                    'page' => $row['page_number'] ?? null,
                    'schedule_row' => $row['schedule_row'] ?? null,
                    'door_number' => $row['door_number'] ?? null,
                    'missing' => $row['missing_fields'],
                ];
            }

            if ($row['width_discrepancy'] ?? false) {
                $notes[] = 'Opening '.(($row['door_number'] ?? null) ?: 'without a number').' on page '.($row['page_number'] ?? '?').' has leaf widths that do not add up to the total opening width.';
            }

            $trace[] = $this->trace($row, $assembly, $leafCount);
        }

        $openings = count($rows);
        $partition = $single + $double + $coiling + $unknown + $windows;
        $leafSum = 0;

        foreach ($rows as $row) {
            if (($row['leaf_count'] ?? null) !== null && in_array($row['assembly'] ?? '', ['single', 'double'], true)) {
                $leafSum += (int) $row['leaf_count'];
            }
        }

        if ($partition !== $openings) {
            $notes[] = 'Single, double, coiling, and undetermined openings add up to '.$partition.'. The schedule count is '.$openings.'.';
        }

        if ($leafSum !== $leaves) {
            $notes[] = 'The leaf rows add up to '.$leafSum.'. The leaf total is '.$leaves.'.';
        }

        $traceOpenings = count($trace);

        if ($traceOpenings !== $openings) {
            $notes[] = 'The traced schedule rows add up to '.$traceOpenings.'. The opening total is '.$openings.'.';
        }

        return [
            'openings' => $openings,
            'leaves' => $leaves,
            'leaves_undetermined' => $coiling + $unknown,
            'single' => $single,
            'double' => $double,
            'coiling' => $coiling,
            'windows' => $windows,
            'unknown_assembly' => $unknown,
            'stainless_steel' => $buckets['stainless_steel'],
            'hollow_metal' => $buckets['hollow_metal'],
            'aluminum' => $buckets['aluminum'],
            'blast' => $buckets['blast'],
            'watertight' => $buckets['watertight'],
            'fire_rated' => $buckets['fire_rated'],
            'other_specialty' => $buckets['other_specialty'],
            'incomplete' => count($incomplete),
            'incomplete_rows' => $incomplete,
            'material_groups' => array_values($materialGroups),
            'manufacturer_groups' => array_values($manufacturerGroups),
            'discrepancy' => $notes !== [],
            'discrepancy_notes' => $notes,
            'trace' => $trace,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isWindow(array $item): bool
    {
        $type = strtolower(trim((string) ($item['door_type'] ?? '')));

        if (in_array($type, ['window', 'windows'], true)) {
            return true;
        }

        $tag = strtoupper(trim((string) ($item['door_number'] ?? '')));

        if (preg_match('/^(?:WIN|W)[-.]?\d/', $tag) === 1) {
            return true;
        }

        $source = (string) ($item['source_text'] ?? '');

        return preg_match('/\bwindows?\b/i', $source) === 1
            && preg_match('/\bdoors?\b/i', $source) !== 1;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function buckets(array $row): array
    {
        $text = strtolower(implode(' ', array_filter([
            $row['door_material'] ?? null,
            $row['material'] ?? null,
            $row['door_type'] ?? null,
            $row['fire_rating'] ?? null,
            $row['comments'] ?? null,
            implode(' ', $row['specialty'] ?? []),
        ])));
        $found = [];

        foreach ([
            'stainless_steel' => '/\bstainless\b|\bss\b|\bsst\b/',
            'hollow_metal' => '/\bhollow\s+metal\b|\bhm\b/',
            'aluminum' => '/\balumin(?:um|ium)\b/',
            'blast' => '/\bblast\b/',
            'watertight' => '/\bwatertight\b|\bflood\b/',
            'fire_rated' => '/\bfire[-\s]?rated\b|\b\d+\s*(?:min|minute|hr|hour)\b/',
            'coiling' => '/\bcoiling\b|\brolling\s+(?:steel|shutter)\b|\boverhead\s+door\b/',
        ] as $bucket => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $found[] = $bucket;
            }
        }

        if (preg_match('/\b(acoustic|security|access door|louver|louvre|specialty)\b/', $text) === 1) {
            $found[] = 'other_specialty';
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function trace(array $row, string $assembly, mixed $leafCount): array
    {
        return [
            'id' => $row['id'] ?? null,
            'page' => $row['page_number'] ?? null,
            'schedule_row' => $row['schedule_row'] ?? null,
            'drawing_number' => $row['drawing_number'] ?? null,
            'door_number' => $row['door_number'] ?? null,
            'source_text' => $row['source_text'] ?? null,
            'openings' => 1,
            'leaves' => $leafCount,
            'assembly' => $assembly,
        ];
    }

    private function dimensionText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $this->inches($text) === null ? null : $text;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function splitPair(string $value): ?array
    {
        if (preg_match('/^(.+?)\s*[\/+]\s*(.+)$/', trim($value), $match) !== 1) {
            return null;
        }

        if ($this->inches($match[1]) === null || $this->inches($match[2]) === null) {
            return null;
        }

        return [trim($match[1]), trim($match[2])];
    }

    private function inches(mixed $value): ?float
    {
        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return null;
        }

        $text = str_replace(['′', '″'], ["'", '"'], $text);

        if (preg_match("/(\\d+)\\s*'\\s*-?\\s*(\\d+)?/", $text, $match) === 1) {
            return ((int) $match[1] * 12) + (int) ($match[2] ?? 0);
        }

        if (preg_match('/(\\d+(?:\\.\\d+)?)\\s*(?:"|in\\b)?/', $text, $match) === 1) {
            return (float) $match[1];
        }

        return null;
    }

    private function fromInches(float $inches): string
    {
        $feet = intdiv((int) round($inches), 12);
        $rest = (int) round($inches) % 12;

        return $feet."'-".$rest.'"';
    }
}
