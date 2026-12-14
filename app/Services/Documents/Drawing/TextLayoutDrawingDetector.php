<?php

namespace App\Services\Documents\Drawing;

use App\Services\Documents\PdfTextLayout;
use Throwable;

class TextLayoutDrawingDetector implements DrawingDetector
{
    public function __construct(private readonly PdfTextLayout $layout) {}

    public function name(): string
    {
        return 'text';
    }

    public function configured(): bool
    {
        return true;
    }

    public function detect(string $pdfPath, int $page, array $categories): array
    {
        try {
            $pages = $this->layout->pages($pdfPath);
        } catch (Throwable) {
            return $this->result('The drawing text could not be read. Enter a mark by hand.', []);
        }

        $sheet = collect($pages)->firstWhere('page', $page);

        if (! is_array($sheet)) {
            return $this->result('That page is not in this drawing.', []);
        }

        return $this->result(
            null,
            $this->detections($sheet, $categories),
        );
    }

    /**
     * @param  array{page: int, width: float, height: float, items: list<array{text: string, x: float, y: float}>}  $sheet
     * @param  list<string>  $categories
     * @return list<array{label: string, category: string, opening_type: string, size: string|null, width: float|null, height: float|null, x: float, y: float, x2: float, y2: float}>
     */
    public function detections(array $sheet, array $categories): array
    {
        $width = max(1, (float) ($sheet['width'] ?? 612));
        $height = max(1, (float) ($sheet['height'] ?? 792));
        $items = $sheet['items'] ?? [];
        $found = [];
        $seen = [];

        foreach ($items as $item) {
            $text = trim((string) ($item['text'] ?? ''));

            if ($text === '' || $this->ignored($text)) {
                continue;
            }

            $category = $this->matchingCategory($text, $categories);

            if ($category === null) {
                continue;
            }

            $label = $this->label($text, $category);
            $key = strtoupper($label).'|'.strtolower($category);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $size = $this->sizeNear($items, (float) ($item['x'] ?? 0), (float) ($item['y'] ?? 0), $text);
            $box = $this->box((float) ($item['x'] ?? 0), (float) ($item['y'] ?? 0), $width, $height);
            $found[] = [
                'label' => $label,
                'category' => $category,
                'opening_type' => $this->openingType($category),
                'size' => $size['label'],
                'width' => $size['width'],
                'height' => $size['height'],
                'x' => $box['x'],
                'y' => $box['y'],
                'x2' => $box['x2'],
                'y2' => $box['y2'],
            ];

            if (count($found) >= 80) {
                break;
            }
        }

        return $found;
    }

    /**
     * @param  list<array{label: string, category: string, opening_type: string, size: string|null, width: float|null, height: float|null, x: float, y: float, x2: float, y2: float}>  $detections
     * @return array{provider: string, configured: bool, message: string|null, detections: list<array{label: string, category: string, opening_type: string, size: string|null, width: float|null, height: float|null, x: float, y: float, x2: float, y2: float}>}
     */
    private function result(?string $message, array $detections): array
    {
        if ($message === null && $detections === []) {
            $message = 'No matching marks were found on this page. Enter a mark by hand.';
        }

        return [
            'provider' => $this->name(),
            'configured' => true,
            'message' => $message,
            'detections' => $detections,
        ];
    }

    /**
     * @param  list<string>  $categories
     */
    private function matchingCategory(string $text, array $categories): ?string
    {
        $haystack = strtolower($text);

        foreach ($categories as $category) {
            $name = trim($category);

            if ($name === '') {
                continue;
            }

            $needle = strtolower($name);

            if (str_contains($haystack, $needle)) {
                return $name;
            }

            foreach ($this->aliases($name) as $alias) {
                if (str_contains($haystack, $alias)) {
                    return $name;
                }
            }

            if ($this->mark($text, $name) !== null) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function aliases(string $category): array
    {
        $key = strtolower($category);

        return match (true) {
            str_contains($key, 'acoustic') => ['acoustic', 'stc'],
            str_contains($key, 'slider') || str_contains($key, 'sliding') => ['slider', 'sliding', 'slide'],
            $key === 'windows' || $key === 'window' => ['window', 'windows'],
            $key === 'doors' || $key === 'door' => ['door', 'doors'],
            default => [],
        };
    }

    private function label(string $text, string $category): string
    {
        return $this->mark($text, $category) ?? $this->short($text);
    }

    private function mark(string $text, string $category): ?string
    {
        $key = strtolower($category);
        $pattern = str_contains($key, 'window')
            ? '/\bW[\s.\-]*(\d{1,4}[A-Z]?)\b/i'
            : (str_contains($key, 'door') || str_contains($key, 'slider') || str_contains($key, 'acoustic')
                ? '/\bD[\s.\-]*(\d{1,4}[A-Z]?)\b/i'
                : null);

        if ($pattern === null || ! preg_match($pattern, $text, $match)) {
            return null;
        }

        $prefix = str_contains($key, 'window') ? 'W' : 'D';

        return $prefix.$match[1];
    }

    private function openingType(string $category): string
    {
        return str_contains(strtolower($category), 'window') ? 'window' : 'door';
    }

    private function ignored(string $text): bool
    {
        return in_array(strtolower($text), ['mark', 'width', 'height', 'type', 'qty', 'quantity'], true);
    }

    private function short(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return mb_strlen($text) > 24 ? mb_substr($text, 0, 24) : $text;
    }

    /**
     * @param  list<array{text: string, x: float, y: float}>  $items
     * @return array{label: string|null, width: float|null, height: float|null}
     */
    private function sizeNear(array $items, float $x, float $y, string $ownText): array
    {
        $chunks = [$ownText];

        foreach ($items as $item) {
            $text = trim((string) ($item['text'] ?? ''));

            if ($text === '' || abs(((float) ($item['y'] ?? 0)) - $y) > 8 || ((float) ($item['x'] ?? 0)) < $x) {
                continue;
            }

            $chunks[] = $text;
        }

        return $this->parseSize(implode(' ', $chunks));
    }

    /**
     * @return array{label: string|null, width: float|null, height: float|null}
     */
    private function parseSize(string $text): array
    {
        $pattern = "/(\\d+)\\s*'\\s*-\\s*(\\d+(?:\\.\\d+)?)\\s*\"/";

        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) || count($matches) < 2) {
            return ['label' => null, 'width' => null, 'height' => null];
        }

        $width = ((float) $matches[0][1] * 12) + (float) $matches[0][2];
        $height = ((float) $matches[1][1] * 12) + (float) $matches[1][2];

        return [
            'label' => $matches[0][0].' x '.$matches[1][0],
            'width' => round($width, 2),
            'height' => round($height, 2),
        ];
    }

    /**
     * @return array{x: float, y: float, x2: float, y2: float}
     */
    private function box(float $x, float $y, float $pageWidth, float $pageHeight): array
    {
        $boxWidth = 56;
        $boxHeight = 18;
        $left = max(0, $x);
        $bottom = max(0, $y);
        $right = min($pageWidth, $left + $boxWidth);
        $top = min($pageHeight, $bottom + $boxHeight);

        return [
            'x' => round($left / $pageWidth, 4),
            'y' => round(1 - ($top / $pageHeight), 4),
            'x2' => round($right / $pageWidth, 4),
            'y2' => round(1 - ($bottom / $pageHeight), 4),
        ];
    }
}
