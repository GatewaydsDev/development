<?php

namespace App\Services\Documents\Drawing;

interface DrawingDetector
{
    public function name(): string;

    public function configured(): bool;

    /**
     * @param  list<string>  $categories
     * @return array{provider: string, configured: bool, message: string|null, detections: list<array{label: string, category: string, opening_type: string, size: string|null, width: float|null, height: float|null, x: float, y: float, x2: float, y2: float}>}
     */
    public function detect(string $pdfPath, int $page, array $categories): array;
}
