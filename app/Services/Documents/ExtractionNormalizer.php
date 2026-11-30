<?php

namespace App\Services\Documents;

class ExtractionNormalizer
{
    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function item(array $raw, string $evidence, bool $imageOnly): array
    {
        $source = mb_substr(trim((string) ($raw['source_text'] ?? '')), 0, 4000);
        $origins = [];
        $review = false;
        $values = [];

        foreach ($this->names() as $name) {
            [$value, $origin, $flagged] = $this->field($raw[$name] ?? null, $evidence, $source, $imageOnly, $name === 'detail_references');
            $values[$name] = $value;
            $origins[$name] = $origin;
            $review = $review || $flagged;
        }

        $specialty = $this->specialties($evidence, $values, $origins);
        $origins['specialty'] = $specialty === [] ? 'missing' : (collect($specialty)->contains(fn (array $item): bool => $item['origin'] === 'inferred') ? 'inferred' : 'explicit');

        if ($origins['specialty'] === 'inferred') {
            $review = true;
        }

        $confidence = $this->confidence($raw['confidence'] ?? null, $values);
        if ($confidence !== null && $confidence < 0.75) {
            $review = true;
        }

        $doorExplicit = $origins['door_number'] === 'explicit' && filled($values['door_number']);
        $assetExplicit = $origins['asset_id'] === 'explicit' && filled($values['asset_id']);

        if (! $doorExplicit && ! $assetExplicit) {
            $review = true;
        }

        return [
            'door_number' => $this->text($values['door_number']),
            'asset_id' => $this->text($values['asset_id']),
            'door_type' => $this->text($values['door_type']),
            'frame_type' => $this->text($values['frame_type']),
            'material' => $this->text($values['material']),
            'door_material' => $this->text($values['door_material']),
            'frame_material' => $this->text($values['frame_material']),
            'frame_profile' => $this->text($values['frame_profile']),
            'width' => $this->text($values['width']),
            'opening_width' => $this->text($values['opening_width']),
            'height' => $this->text($values['height']),
            'thickness' => $this->text($values['thickness']),
            'active_leaf' => $this->text($values['active_leaf']),
            'inactive_leaf' => $this->text($values['inactive_leaf']),
            'active_leaf_width' => $this->text($values['active_leaf_width']),
            'inactive_leaf_width' => $this->text($values['inactive_leaf_width']),
            'fire_rating' => $this->text($values['fire_rating']),
            'head_detail' => $this->text($values['head_detail']),
            'jamb_detail' => $this->text($values['jamb_detail']),
            'hardware_set' => $this->text($values['hardware_set']),
            'threshold' => $this->text($values['threshold']),
            'specification_section' => $this->text($values['specification_section']),
            'comments' => $this->text($values['comments'], 2000),
            'manufacturer' => $this->text($values['manufacturer']),
            'detail_references' => array_values(array_filter(array_map(fn (mixed $item): string => trim((string) $item), (array) $values['detail_references']))),
            'specialty' => array_column($specialty, 'name'),
            'source_text' => $source === '' ? null : $source,
            'confidence' => $confidence,
            'field_origins' => $origins,
            'verification_status' => $review ? 'needs_review' : 'unverified',
            'countable' => $doorExplicit || $assetExplicit,
        ];
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return [
            'door_number', 'asset_id', 'door_type', 'frame_type', 'material', 'door_material', 'frame_material', 'frame_profile',
            'width', 'opening_width', 'height', 'thickness', 'active_leaf', 'inactive_leaf', 'active_leaf_width', 'inactive_leaf_width',
            'fire_rating', 'head_detail', 'jamb_detail', 'hardware_set', 'threshold', 'specification_section', 'comments', 'manufacturer',
            'detail_references',
        ];
    }

    /**
     * @return array{0: mixed, 1: string, 2: bool}
     */
    private function field(mixed $raw, string $evidence, string $source, bool $imageOnly, bool $list): array
    {
        $origin = 'missing';
        $confidence = null;
        $value = $raw;

        if (is_array($raw) && array_key_exists('value', $raw)) {
            $value = $raw['value'];
            $origin = strtolower(trim((string) ($raw['origin'] ?? 'inferred')));
            $confidence = $raw['confidence'] ?? null;
        } elseif ($value !== null && $value !== '' && $value !== []) {
            $origin = 'inferred';
        }

        if (in_array($origin, ['illegible', 'unreadable'], true)) {
            return [$list ? [] : null, 'missing', true];
        }

        if ($list) {
            $value = array_values(array_filter(array_map(fn (mixed $item): string => trim((string) $item), (array) $value)));
            $blank = $value === [];
        } else {
            $value = trim((string) ($value ?? ''));
            $blank = $value === '';
            $value = $blank ? null : mb_substr($value, 0, 255);
        }

        if ($blank || $origin === 'missing') {
            return [$list ? [] : null, 'missing', false];
        }

        $shown = $list
            ? collect($value)->every(fn (string $item): bool => $this->appears($item, $evidence))
            : $this->appears((string) $value, $evidence);

        if ($origin === 'explicit' && ! $shown) {
            if ($imageOnly && $source !== '' && ($list ? collect($value)->every(fn (string $item): bool => $this->appears($item, $source)) : $this->appears((string) $value, $source))) {
                return [$value, 'explicit', true];
            }

            return [$list ? [] : null, 'missing', true];
        }

        if ($origin !== 'explicit') {
            return [$value, 'inferred', true];
        }

        return [$value, 'explicit', $confidence !== null && (float) $confidence < 0.75];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $origins
     * @return list<array{name: string, origin: string}>
     */
    private function specialties(string $evidence, array $values, array $origins): array
    {
        $found = [];
        $phrases = [
            'hollow metal' => '/\bhollow\s+metal\b|\bhm\b/i',
            'stainless steel' => '/\bstainless(?:\s+steel)?\b|\bss\b|\bsst\b/i',
            'aluminum' => '/\balumin(?:um|ium)\b/i',
            'blast' => '/\bblast\b/i',
            'watertight' => '/\bwatertight\b/i',
            'flood' => '/\bflood\b/i',
            'fire-rated' => '/\bfire[-\s]?rated\b|\b\d+\s*(?:min|minute|hr|hour)\b/i',
            'acoustic' => '/\bacoustic\b|\bstc\b/i',
            'security' => '/\bsecurity\b/i',
            'overhead coiling' => '/\boverhead\s+coiling\b|\bcoiling\s+door\b/i',
            'rolling steel shutter' => '/\brolling\s+steel\b|\brolling\s+shutter\b/i',
            'access door' => '/\baccess\s+door\b/i',
            'louver' => '/\blouv(?:er|re)s?\b/i',
            'specialty assembly' => '/\bspecialty\b/i',
        ];

        foreach ($phrases as $name => $pattern) {
            $inEvidence = preg_match($pattern, $evidence) === 1;
            $inValue = preg_match($pattern, implode(' ', array_filter([
                $values['door_type'] ?? null,
                $values['material'] ?? null,
                $values['door_material'] ?? null,
                $values['fire_rating'] ?? null,
                $values['frame_type'] ?? null,
            ]))) === 1;

            if ($name === 'fire-rated' && $origins['fire_rating'] === 'explicit' && filled($values['fire_rating'])) {
                $found[] = ['name' => $name, 'origin' => 'explicit'];

                continue;
            }

            if ($inEvidence && $inValue) {
                $abbreviation = ($name === 'hollow metal' && preg_match('/hollow\s+metal/i', $evidence) !== 1)
                    || ($name === 'stainless steel' && preg_match('/stainless/i', $evidence) !== 1);
                $found[] = ['name' => $name, 'origin' => $abbreviation ? 'inferred' : 'explicit'];
            }
        }

        return $found;
    }

    private function appears(string $value, string $evidence): bool
    {
        $needle = $this->compact($value);
        $haystack = $this->compact($evidence);

        if ($needle === '' || strlen($needle) < 2) {
            return false;
        }

        return str_contains($haystack, $needle);
    }

    private function compact(string $value): string
    {
        $value = str_replace(['′', '″', '“', '”', '’', '×'], ["'", '"', '"', '"', "'", 'x'], $value);
        $value = strtolower($value);

        return (string) preg_replace('/\s+/', '', $value);
    }

    private function confidence(mixed $raw, array $values): ?float
    {
        if ($raw === null || $raw === '') {
            $raw = ($values['door_number'] ?? null) && (($values['width'] ?? null) || ($values['height'] ?? null)) ? 0.9 : 0.62;
        }

        $number = (float) $raw;

        if ($number > 1 && $number <= 100) {
            $number = $number / 100;
        }

        return round(max(0, min(1, $number)), 4);
    }

    private function text(mixed $value, int $limit = 255): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $limit);
    }
}
