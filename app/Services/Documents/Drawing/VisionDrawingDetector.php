<?php

namespace App\Services\Documents\Drawing;

use App\Services\Documents\PdfPageImageRenderer;
use App\Services\Documents\PdfTextLayout;
use Illuminate\Support\Facades\Http;
use Throwable;

class VisionDrawingDetector implements DrawingDetector
{
    public function __construct(
        private readonly PdfTextLayout $layout,
        private readonly PdfPageImageRenderer $images,
    ) {}

    public function name(): string
    {
        return 'vision';
    }

    public function configured(): bool
    {
        $url = trim((string) config('services.ai.base_url'));
        $model = trim((string) config('services.ai.vision_model'));

        if ($url === '' || $model === '') {
            return false;
        }

        if (trim((string) config('services.ai.key')) !== '') {
            return true;
        }

        return (bool) preg_match('#://(127\.0\.0\.1|localhost|\[::1\])([:/]|$)#i', $url);
    }

    public function detect(string $pdfPath, int $page, array $categories): array
    {
        if (! $this->configured()) {
            return [
                'provider' => $this->name(),
                'configured' => false,
                'message' => 'The vision service is not configured. Add AI_BASE_URL, AI_VISION_MODEL, and AI_API_KEY, or enter a mark by hand.',
                'detections' => [],
            ];
        }

        $evidence = $this->evidence($pdfPath, $page);
        $image = $this->images->render($pdfPath, $page, storage_path('app/private/takeoffs/detection-page-'.$page.'.png'));
        $content = [
            ['type' => 'text', 'text' => $this->prompt($categories, $evidence)],
        ];

        if (is_string($image) && is_file($image)) {
            $bytes = file_get_contents($image);
            @unlink($image);

            if ($bytes !== false) {
                $content[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:image/png;base64,'.base64_encode($bytes)],
                ];
            }
        }

        $payload = $this->request($content);
        $detections = $this->normalize(is_array($payload['items'] ?? null) ? $payload['items'] : [], $categories);

        return [
            'provider' => $this->name(),
            'configured' => true,
            'message' => $detections === []
                ? 'The vision service found no matching marks on this page. Enter a mark by hand.'
                : null,
            'detections' => $detections,
        ];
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
                    ['role' => 'system', 'content' => 'Reply with JSON only. Do not invent marks that are not on the page.'],
                    ['role' => 'user', 'content' => $content],
                ],
            ]);
        } catch (Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $raw = $response->json('choices.0.message.content');

        if (! is_string($raw)) {
            return is_array($raw) ? $raw : null;
        }

        $raw = trim($raw);
        $raw = preg_replace('/^```(?:json)?|```$/m', '', $raw) ?? $raw;
        $decoded = json_decode(trim($raw), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  list<string>  $categories
     */
    private function prompt(array $categories, string $evidence): string
    {
        $list = implode(', ', $categories);

        return <<<PROMPT
        Find openings on this drawing page for these categories only: {$list}.
        Return JSON: {"items":[{"label":"D1","category":"Doors","opening_type":"door","size":"3'-0\\" x 7'-0\\"","width":36,"height":84,"x":0.1,"y":0.2,"x2":0.16,"y2":0.24}]}
        x, y, x2, y2 are fractions of the page from the top-left, between 0 and 1.
        opening_type is "window" only for a window category, otherwise "door".
        Use width and height in inches when a size is printed. Use null when it is not shown.

        Page text:
        {$evidence}
        PROMPT;
    }

    private function evidence(string $pdfPath, int $page): string
    {
        try {
            $pages = $this->layout->pages($pdfPath);
        } catch (Throwable) {
            return '';
        }

        $sheet = collect($pages)->firstWhere('page', $page);

        if (! is_array($sheet)) {
            return '';
        }

        $lines = [];

        foreach ($sheet['items'] ?? [] as $item) {
            $text = trim((string) ($item['text'] ?? ''));

            if ($text !== '') {
                $lines[] = $text;
            }
        }

        return mb_substr(implode("\n", $lines), 0, 12000);
    }

    /**
     * @param  list<mixed>  $items
     * @param  list<string>  $categories
     * @return list<array{label: string, category: string, opening_type: string, size: string|null, width: float|null, height: float|null, x: float, y: float, x2: float, y2: float}>
     */
    private function normalize(array $items, array $categories): array
    {
        $allowed = [];

        foreach ($categories as $category) {
            $allowed[strtolower(trim($category))] = trim($category);
        }

        $detections = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $category = trim((string) ($item['category'] ?? ''));
            $known = $allowed[strtolower($category)] ?? null;

            if ($known === null || trim((string) ($item['label'] ?? '')) === '') {
                continue;
            }

            $x = $this->unit($item['x'] ?? null);
            $y = $this->unit($item['y'] ?? null);
            $x2 = $this->unit($item['x2'] ?? null);
            $y2 = $this->unit($item['y2'] ?? null);

            if ($x === null || $y === null || $x2 === null || $y2 === null || $x2 <= $x || $y2 <= $y) {
                continue;
            }

            $detections[] = [
                'label' => mb_substr(trim((string) $item['label']), 0, 24),
                'category' => $known,
                'opening_type' => str_contains(strtolower($known), 'window') ? 'window' : 'door',
                'size' => $this->nullableString($item['size'] ?? null),
                'width' => $this->dimension($item['width'] ?? null),
                'height' => $this->dimension($item['height'] ?? null),
                'x' => $x,
                'y' => $y,
                'x2' => $x2,
                'y2' => $y2,
            ];

            if (count($detections) >= 80) {
                break;
            }
        }

        return $detections;
    }

    private function unit(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return round(max(0, min(1, (float) $value)), 4);
    }

    private function dimension(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number > 0 ? round($number, 2) : null;
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, 80);
    }
}
