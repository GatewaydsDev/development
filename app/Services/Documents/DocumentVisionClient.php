<?php

namespace App\Services\Documents;

use Illuminate\Support\Facades\Http;

class DocumentVisionClient
{
    public function available(): bool
    {
        return trim((string) config('services.ai.base_url')) !== ''
            && trim((string) config('services.ai.vision_model')) !== '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function extract(string $evidence, ?string $imagePath, array $identity): array
    {
        if (! $this->available()) {
            return [];
        }

        $content = [
            ['type' => 'text', 'text' => $this->prompt(mb_substr($evidence, 0, 12000), $identity)],
        ];

        if ($imagePath !== null && is_file($imagePath)) {
            $bytes = file_get_contents($imagePath);

            if ($bytes !== false) {
                $content[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:image/png;base64,'.base64_encode($bytes)],
                ];
            }
        }

        $payload = $this->request($content);

        if ($payload === null && count($content) > 1) {
            $payload = $this->request([$content[0]]);
        }

        return is_array($payload['items'] ?? null) ? $payload['items'] : [];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return array<string, mixed>|null
     */
    private function request(array $content): ?array
    {
        $request = Http::connectTimeout(8)
            ->timeout(max(10, (int) config('services.ai.vision_timeout', 90)))
            ->acceptJson();
        $key = trim((string) config('services.ai.key'));

        if ($key !== '') {
            $request = $request->withToken($key);
        }

        try {
            $response = $request->post(rtrim((string) config('services.ai.base_url'), '/').'/chat/completions', [
                'model' => config('services.ai.vision_model'),
                'temperature' => 0,
                'stream' => false,
                'messages' => [
                    ['role' => 'system', 'content' => $this->instructions()],
                    ['role' => 'user', 'content' => $content],
                ],
            ]);
        } catch (\Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        return $this->decode($response->json('choices.0.message.content'));
    }

    private function instructions(): string
    {
        return implode(' ', [
            'You extract construction openings for Gateway Door Systems.',
            'Use only words and symbols visible in the page text or the page image.',
            'If a value is not shown, return null and origin "missing".',
            'If a value is illegible, return null and origin "illegible".',
            'origin "explicit" means the drawing shows that value.',
            'origin "inferred" means you interpreted a symbol or abbreviation.',
            'Do not invent door numbers, sizes, ratings, or materials.',
            'Reply with JSON only.',
        ]);
    }

    /**
     * @param  array{drawing_number: ?string, sheet_title: ?string, revision_label: ?string, project_name: ?string, kinds: list<string>}  $identity
     */
    private function prompt(string $evidence, array $identity): string
    {
        $kinds = implode(', ', $identity['kinds'] ?? []) ?: 'unknown';

        return <<<PROMPT
        Read this construction page. Sheet {$identity['drawing_number']}. Title {$identity['sheet_title']}. Kinds: {$kinds}.
        Return JSON with an "items" array. Each item uses this shape for every field: {"value": string or null, "origin": "explicit"|"inferred"|"missing"|"illegible", "confidence": number from 0 to 1 or null}.
        Fields: door_number, asset_id, door_type, frame_type, material, door_material, frame_material, frame_profile, width, opening_width, height, thickness, active_leaf, inactive_leaf, active_leaf_width, inactive_leaf_width, fire_rating, head_detail, jamb_detail, hardware_set, threshold, specification_section, comments, manufacturer.
        A pair is one opening with two leaf widths. A coiling door is one assembly, not two hinged leaves.
        detail_references is {"value": array of strings, "origin": "...", "confidence": number}.
        Also include source_text, the exact line or cell text you used.
        Recognize only when shown: hollow metal, stainless steel, aluminum, blast, watertight, flood, fire-rated, acoustic, security, overhead coiling, rolling steel shutter, access door, louver, specialty assembly.
        Read schedules row by row. Do not count the same door twice on this page.

        Page text:
        {$evidence}
        PROMPT;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(mixed $content): ?array
    {
        if (! is_string($content)) {
            return null;
        }

        $content = trim($content);
        $content = preg_replace('/^```(?:json)?|```$/m', '', $content) ?? $content;
        $decoded = json_decode(trim($content), true);

        return is_array($decoded) ? $decoded : null;
    }
}
