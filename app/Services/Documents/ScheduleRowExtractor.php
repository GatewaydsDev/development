<?php

namespace App\Services\Documents;

class ScheduleRowExtractor
{
    /**
     * Rows whose columns are explicit on the page. Nothing is guessed beyond the cell text.
     *
     * @param  list<array{text: string, x: float, y: float}>  $items
     * @return list<array<string, mixed>>
     */
    public function rows(array $items): array
    {
        $grouped = $this->grouped($items);
        $header = null;
        $found = [];

        foreach ($grouped as $row) {
            $collapsed = $this->collapsed($row['cells']);

            if ($collapsed !== []) {
                array_push($found, ...$collapsed);

                continue;
            }

            $roles = $this->headerRoles($row['cells']);

            if (count($roles) >= 2) {
                $header = $roles;

                continue;
            }

            if ($header === null) {
                $line = $this->lineItem($row['cells']);

                if ($line !== null) {
                    $found[] = $line;
                }

                continue;
            }

            $values = $this->assign($row['cells'], $header);

            if (($values['door_number'] ?? '') === '') {
                continue;
            }

            $found[] = $this->explicit($values, $this->joined($row['cells']));
        }

        return $found;
    }

    /**
     * @param  list<array{text: string, x: float, y: float}>  $items
     * @return list<array{y: float, cells: list<array{text: string, x: float}>}>
     */
    private function grouped(array $items): array
    {
        $buckets = [];

        foreach ($items as $item) {
            $text = trim($item['text']);

            if ($text === '') {
                continue;
            }

            $key = (int) round(((float) $item['y']) / 4);
            $buckets[$key]['y'] = (float) $item['y'];
            $buckets[$key]['cells'][] = ['text' => $text, 'x' => (float) $item['x']];
        }

        uasort($buckets, fn (array $a, array $b): int => $b['y'] <=> $a['y']);

        return array_values($buckets);
    }

    /**
     * @param  list<array{text: string, x: float}>  $cells
     * @return list<array{role: string, x: float}>
     */
    private function headerRoles(array $cells): array
    {
        $roles = [];

        foreach ($cells as $cell) {
            $role = $this->role($cell['text']);

            if ($role !== null) {
                $roles[] = ['role' => $role, 'x' => $cell['x']];
            }
        }

        return $roles;
    }

    private function role(string $text): ?string
    {
        $text = strtolower($text);
        $text = trim((string) preg_replace('/[^a-z0-9#]+/', ' ', $text));

        if ($text === '' || strlen($text) > 40) {
            return null;
        }

        return match (true) {
            preg_match('/^(marks|mark|tags|tag|door no|door number|door mark|number|no|opening)$/', $text) === 1 => 'door_number',
            preg_match('/^(asset|asset id|id)$/', $text) === 1 => 'asset_id',
            preg_match('/^(opening width|total width|width|w)$/', $text) === 1 => 'width',
            preg_match('/^(active width|active leaf width)$/', $text) === 1 => 'active_leaf_width',
            preg_match('/^(inactive width|inactive leaf width)$/', $text) === 1 => 'inactive_leaf_width',
            preg_match('/^(height|ht|h)$/', $text) === 1 => 'height',
            preg_match('/^(size|opening size)$/', $text) === 1 => 'size',
            preg_match('/^(thickness|thk|thick)$/', $text) === 1 => 'thickness',
            preg_match('/^(door type|type)$/', $text) === 1 => 'door_type',
            preg_match('/^(frame type|frame)$/', $text) === 1 => 'frame_type',
            preg_match('/^(door material|material|matl)$/', $text) === 1 => 'material',
            preg_match('/^(frame material)$/', $text) === 1 => 'frame_material',
            preg_match('/^(frame profile|profile)$/', $text) === 1 => 'frame_profile',
            preg_match('/^(head detail|head)$/', $text) === 1 => 'head_detail',
            preg_match('/^(jamb detail|jamb)$/', $text) === 1 => 'jamb_detail',
            preg_match('/^(manufacturer|mfr)$/', $text) === 1 => 'manufacturer',
            preg_match('/^(fire rating|fire label|fire|rating)$/', $text) === 1 => 'fire_rating',
            preg_match('/^(hardware set|hardware|hdwr|hw set|hw)$/', $text) === 1 => 'hardware_set',
            preg_match('/^(threshold|sill)$/', $text) === 1 => 'threshold',
            preg_match('/^(spec|specification|spec section)$/', $text) === 1 => 'specification_section',
            preg_match('/^(detail|details|detail ref)$/', $text) === 1 => 'detail_references',
            preg_match('/^(comments|comment|remarks|notes)$/', $text) === 1 => 'comments',
            preg_match('/^(active|active leaf)$/', $text) === 1 => 'active_leaf',
            preg_match('/^(inactive|inactive leaf)$/', $text) === 1 => 'inactive_leaf',
            default => null,
        };
    }

    /**
     * @param  list<array{text: string, x: float}>  $cells
     * @param  list<array{role: string, x: float}>  $header
     * @return array<string, string>
     */
    private function assign(array $cells, array $header): array
    {
        $values = [];

        foreach ($cells as $cell) {
            $role = null;
            $distance = null;

            foreach ($header as $column) {
                $gap = abs($cell['x'] - $column['x']);

                if ($distance === null || $gap < $distance) {
                    $distance = $gap;
                    $role = $column['role'];
                }
            }

            if ($role === null || ($distance !== null && $distance > 80)) {
                continue;
            }

            $values[$role] = trim(($values[$role] ?? '').' '.$cell['text']);
        }

        if (isset($values['size']) && ! isset($values['width'])) {
            $size = $this->splitSize($values['size']);
            $values['width'] = $size['width'] ?? '';
            $values['height'] = $size['height'] ?? '';
        }

        if (! $this->mark($values['door_number'] ?? '')) {
            $values['door_number'] = '';
        }

        return $values;
    }

    /**
     * @param  list<array{text: string, x: float}>  $cells
     * @return array<string, mixed>|null
     */
    private function lineItem(array $cells): ?array
    {
        $line = $this->joined($cells);

        if (preg_match('/^([A-Z]{0,4}-?\d{1,5}[A-Z]?)\b/i', $line, $mark) !== 1 || ! $this->mark($mark[1])) {
            return null;
        }

        $size = $this->splitSize($line);

        if ($size === null) {
            return null;
        }

        return $this->explicit([
            'door_number' => strtoupper($mark[1]),
            'width' => $size['width'],
            'height' => $size['height'],
        ], $line);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function explicit(array $values, string $source): array
    {
        $fields = [];

        foreach ([
            'door_number', 'asset_id', 'door_type', 'frame_type', 'material', 'door_material', 'frame_material', 'frame_profile',
            'width', 'opening_width', 'height', 'thickness', 'active_leaf', 'inactive_leaf', 'active_leaf_width', 'inactive_leaf_width',
            'fire_rating', 'head_detail', 'jamb_detail', 'hardware_set', 'threshold', 'specification_section', 'comments', 'manufacturer',
        ] as $name) {
            $value = trim((string) ($values[$name] ?? ''));
            $fields[$name] = [
                'value' => $value === '' ? null : $value,
                'origin' => $value === '' ? 'missing' : 'explicit',
                'confidence' => $value === '' ? null : 0.9,
            ];
        }

        $details = trim((string) ($values['detail_references'] ?? ''));
        $fields['detail_references'] = [
            'value' => $details === '' ? [] : [$details],
            'origin' => $details === '' ? 'missing' : 'explicit',
            'confidence' => $details === '' ? null : 0.9,
        ];
        $fields['source_text'] = mb_substr($source, 0, 4000);
        $door = $fields['door_number']['value'];
        $sized = $fields['width']['value'] || $fields['height']['value'];
        $fields['confidence'] = $door && $sized ? 0.9 : 0.62;

        return $fields;
    }

    /**
     * @param  list<array{text: string, x: float}>  $cells
     */
    private function joined(array $cells): string
    {
        usort($cells, fn (array $a, array $b): int => $a['x'] <=> $b['x']);

        return trim(implode(' ', array_map(fn (array $cell): string => $cell['text'], $cells)));
    }

    /**
     * Some schedule text is stored at one coordinate. The pieces stay in reading order.
     *
     * @param  list<array{text: string, x: float}>  $cells
     * @return list<array<string, mixed>>
     */
    private function collapsed(array $cells): array
    {
        if (count($cells) < 12) {
            return [];
        }

        $xs = array_map(fn (array $cell): float => $cell['x'], $cells);

        if (max($xs) - min($xs) > 1) {
            return [];
        }

        $texts = array_values(array_map(fn (array $cell): string => trim($cell['text']), $cells));
        $starts = [];

        foreach ($texts as $index => $text) {
            if (preg_match('/^\d{2}\.\d{2,3}\.[A-Z0-9]+\.\d{2}$/i', $text) === 1) {
                $starts[] = $index;
            }
        }

        if (count($starts) < 2) {
            return [];
        }

        $rows = [];

        foreach ($starts as $position => $start) {
            $tokens = array_slice($texts, $start, ($starts[$position + 1] ?? count($texts)) - $start);
            $row = $this->collapsedRow($tokens);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $tokens
     * @return array<string, mixed>|null
     */
    private function collapsedRow(array $tokens): ?array
    {
        $door = null;

        foreach (array_slice($tokens, 1) as $token) {
            if (preg_match('/^([A-Z]{0,4}\d*-\d+)\b/i', $token, $mark) === 1) {
                $door = strtoupper($mark[1]);

                break;
            }
        }

        if ($door === null) {
            return null;
        }

        $dimensions = [];

        foreach ($tokens as $token) {
            if (preg_match_all('/\d+\'\s*-\s*\d+(?:\s+\d+\/\d+)?\s*"/', $token, $found) > 0) {
                array_push($dimensions, ...$found[0]);
            }
        }

        $width = trim($dimensions[0] ?? '');
        $second = trim($dimensions[1] ?? '');
        $third = trim($dimensions[2] ?? '');
        $inactive = $third !== '' && ! $this->zeroDimension($second) ? $second : '';
        $height = $third !== '' ? $third : $second;
        $thickness = '';
        $head = '';
        $jamb = '';
        $fire = '';
        $hardware = '';
        $material = '';
        $frame = '';
        $profile = '';
        $comments = '';

        foreach ($tokens as $token) {
            if ($thickness === '' && preg_match('/^(\d+\s+\d+\/\d+"|\d+")\b/', $token, $match) === 1) {
                $thickness = $match[1];

                if (preg_match('/(\d+\/A-\d+.*)$/i', $token, $detail) === 1) {
                    $head = trim($detail[1]);
                }
            }

            if ($jamb === '' && preg_match('/^\d+\/A-\d+/i', $token) === 1) {
                $jamb = $token;
            }

            if ($fire === '' && preg_match('/((?:\d+\s+\d+\/\d+|\d+\/\d+|\d+)\s*HR)\b/i', $token, $match) === 1) {
                $fire = strtoupper(preg_replace('/\s+/', ' ', trim($match[1])) ?? '');

                if (preg_match('/\b(\d+[A-Z])\s*$/', $token, $set) === 1) {
                    $hardware = strtoupper($set[1]);
                }
            }

            if ($frame === '' && preg_match('/\b(F-\d+)\b/', $token, $match) === 1) {
                $frame = strtoupper($match[1]);
            }

            if ($profile === '' && preg_match('/^(FP-\d+)$/i', $token, $match) === 1) {
                $profile = strtoupper($match[1]);
            }

            if ($material === '' && preg_match('/\b(SST|HM|AL|FG|CE)\b/', $token, $match) === 1) {
                $material = strtoupper($match[1]);
            }

            if ($comments === '' && preg_match('/\d{2}\s+\d{2}|DOORS|HARDWARE|FLOOD/i', $token) === 1) {
                $comments = $token;
            }

            if ($hardware === '' && preg_match('/^\d+[A-Z]$/i', $token) === 1) {
                $hardware = strtoupper($token);
            }
        }

        return $this->explicit([
            'door_number' => $door,
            'asset_id' => $tokens[0],
            'width' => $inactive === '' ? $width : $width.' / '.$inactive,
            'active_leaf_width' => $width,
            'inactive_leaf_width' => $inactive,
            'height' => $height,
            'thickness' => $thickness,
            'door_material' => $material,
            'frame_type' => $frame,
            'frame_profile' => $profile,
            'fire_rating' => $fire,
            'head_detail' => $head,
            'jamb_detail' => $jamb,
            'hardware_set' => $hardware,
            'comments' => $comments,
        ], implode(' ', $tokens));
    }

    private function zeroDimension(string $value): bool
    {
        return preg_match("/^0\\s*'\\s*-\\s*0(?:\\s*\"|\\s*$)/", trim($value)) === 1;
    }

    private function mark(string $text): bool
    {
        $text = strtoupper(trim($text));

        return $text !== '' && preg_match('/^[A-Z]{0,4}-?\d{1,5}[A-Z]?$/', $text) === 1;
    }

    /**
     * @return array{width: string, height: string}|null
     */
    private function splitSize(string $text): ?array
    {
        if (preg_match('/(\d+\s*[\'′]\s*-?\s*\d{0,2}\s*(?:["″]|in\.?)?)\s*[x×]\s*(\d+\s*[\'′]\s*-?\s*\d{0,2}\s*(?:["″]|in\.?)?)/iu', $text, $match) !== 1
            && preg_match('/(\d+(?:\.\d+)?\s*(?:mm|cm|in|["″])?)\s*[x×]\s*(\d+(?:\.\d+)?\s*(?:mm|cm|in|["″])?)/iu', $text, $match) !== 1) {
            return null;
        }

        return [
            'width' => trim($match[1]),
            'height' => trim($match[2]),
        ];
    }
}
