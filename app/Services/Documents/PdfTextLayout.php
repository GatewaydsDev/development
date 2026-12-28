<?php

namespace App\Services\Documents;

use Smalot\PdfParser\Parser;
use Throwable;

class PdfTextLayout
{
    /**
     * Every page, with the text pieces and their PDF coordinates.
     *
     * @return list<array{page: int, width: float, height: float, items: list<array{text: string, x: float, y: float}>}>
     */
    public function pages(string $path): array
    {
        $previous = ini_get('memory_limit');
        @ini_set('memory_limit', '512M');

        try {
            $parsed = (new Parser)->parseFile($path);
            $pdfPages = array_values($parsed->getPages());
        } catch (Throwable $exception) {
            if (is_string($previous) && $previous !== '') {
                @ini_set('memory_limit', $previous);
            }

            throw new \RuntimeException('The PDF could not be read.', 0, $exception);
        }

        $pages = [];

        foreach ($pdfPages as $index => $page) {
            $box = $this->mediaBox($page->getDetails());
            $items = [];

            foreach ($page->getDataTm() as $entry) {
                $matrix = $entry[0] ?? null;
                $text = trim((string) ($entry[1] ?? ''));

                if (! is_array($matrix) || $text === '') {
                    continue;
                }

                $items[] = [
                    'text' => $text,
                    'x' => round((float) ($matrix[4] ?? 0), 2),
                    'y' => round((float) ($matrix[5] ?? 0), 2),
                ];
            }

            $plainLines = $this->plainLines($page->getText());

            if ($plainLines !== [] && ($items === [] || $this->positionedTextIsThin($items, $plainLines))) {
                $items = $this->plainItems($plainLines, $box['height']);
            }

            $pages[] = [
                'page' => $index + 1,
                'width' => $box['width'],
                'height' => $box['height'],
                'items' => $items,
            ];
        }

        if (is_string($previous) && $previous !== '') {
            @ini_set('memory_limit', $previous);
        }

        return $pages;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{width: float, height: float}
     */
    private function mediaBox(array $details): array
    {
        $box = $details['MediaBox'] ?? [0, 0, 612, 792];

        if (is_string($box)) {
            $box = preg_split('/\s+/', trim($box)) ?: [];
        }

        $originX = (float) ($box[0] ?? 0);
        $originY = (float) ($box[1] ?? 0);
        $width = (float) ($box[2] ?? 612) - $originX;
        $height = (float) ($box[3] ?? 792) - $originY;

        return [
            'width' => max(1.0, $width),
            'height' => max(1.0, $height),
        ];
    }

    /**
     * @return list<string>
     */
    private function plainLines(string $text): array
    {
        $lines = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * A generated openings PDF often has a text layer the coordinate reader barely sees.
     *
     * @param  list<array{text: string, x: float, y: float}>  $items
     * @param  list<string>  $plainLines
     */
    private function positionedTextIsThin(array $items, array $plainLines): bool
    {
        $positioned = trim(implode(' ', array_map(fn (array $item): string => $item['text'], $items)));
        $plain = implode("\n", $plainLines);

        if ($plain !== '' && mb_strlen($positioned) < (int) (mb_strlen($plain) * 0.6)) {
            return true;
        }

        $buckets = [];

        foreach ($items as $item) {
            $buckets[(int) round(((float) $item['y']) / 4)] = true;
        }

        return count($plainLines) >= 4 && count($buckets) <= 2;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{text: string, x: float, y: float}>
     */
    private function plainItems(array $lines, float $height): array
    {
        $items = [];

        foreach ($lines as $offset => $line) {
            $items[] = [
                'text' => $line,
                'x' => 36.0,
                'y' => round($height - (12 * ($offset + 1)), 2),
            ];
        }

        return $items;
    }
}
