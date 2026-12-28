<?php

namespace App\Services\Documents;

class PageOcr
{
    /**
     * Read a rendered page when the PDF has no text layer.
     * Tesseract supplies the words. A vision model is the fallback when it is not installed.
     */
    public function read(?string $imagePath): ?string
    {
        if ($imagePath === null || ! is_file($imagePath) || ! function_exists('shell_exec')) {
            return null;
        }

        $binary = trim((string) shell_exec('command -v tesseract'));

        if ($binary === '') {
            return null;
        }

        $command = escapeshellarg($binary).' '.escapeshellarg($imagePath).' stdout --psm 6 2>/dev/null';
        $text = trim((string) shell_exec($command));

        return $text === '' ? null : $text;
    }

    /**
     * @return list<array{text: string, x: float, y: float}>
     */
    public function lines(?string $text): array
    {
        $items = [];
        $y = 760.0;

        foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $items[] = ['text' => $line, 'x' => 36.0, 'y' => $y];
            $y -= 14;
        }

        return $items;
    }
}
