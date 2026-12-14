<?php

namespace App\Services\Documents\Drawing;

class DrawingDetectionService
{
    public function __construct(
        private readonly TextLayoutDrawingDetector $text,
        private readonly VisionDrawingDetector $vision,
    ) {}

    /**
     * @param  list<string>  $categories
     * @return array{provider: string, configured: bool, message: string|null, detections: list<array{label: string, category: string, opening_type: string, size: string|null, width: float|null, height: float|null, x: float, y: float, x2: float, y2: float}>}
     */
    public function detect(string $pdfPath, int $page, array $categories): array
    {
        $categories = $this->categories($categories);
        $choice = strtolower(trim((string) config('takeoffs.detection_provider', 'auto')));

        if ($choice === 'vision') {
            return $this->vision->detect($pdfPath, $page, $categories);
        }

        if ($choice === 'text') {
            return $this->text->detect($pdfPath, $page, $categories);
        }

        if ($this->vision->configured()) {
            $seen = $this->vision->detect($pdfPath, $page, $categories);

            if ($seen['detections'] !== []) {
                return $seen;
            }
        }

        return $this->text->detect($pdfPath, $page, $categories);
    }

    /**
     * @param  list<string>  $categories
     * @return list<string>
     */
    private function categories(array $categories): array
    {
        $clean = [];

        foreach ($categories as $category) {
            $name = trim($category);

            if ($name === '') {
                continue;
            }

            $clean[strtolower($name)] = mb_substr($name, 0, 40);
        }

        if ($clean === []) {
            return ['Doors', 'Windows'];
        }

        return array_values($clean);
    }
}
