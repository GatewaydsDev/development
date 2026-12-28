<?php

namespace App\Support;

use App\Models\AddendumReading;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Process;
use Throwable;

class AddendumKeywordScan
{
    /**
     * @param  list<string>  $keywords
     * @return array{findings: list<array<string, string>>, counts: array<string, int>, missing: list<string>, page_count: int}
     */
    public function scanFile(UploadedFile $file, array $keywords, ?string $title = null, ?callable $progress = null): array
    {
        set_time_limit($progress ? 180 : 90);
        $pages = $this->pagesFromFile($file, $progress);

        if ($progress) {
            $progress(92, 'Checking the pages');
        }

        return $this->scanPages($pages, $keywords, $title);
    }

    /**
     * @param  list<string>  $keywords
     * @return array{findings: list<array<string, mixed>>, counts: array<string, int>, missing: list<string>, page_count: int}
     */
    public function scanDrawing(UploadedFile $file, array $keywords, ?callable $progress = null): array
    {
        set_time_limit($progress ? 180 : 75);

        if (strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages([
                'document' => 'Upload a PDF drawing set.',
            ]);
        }

        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([
                'document' => 'The file could not be read.',
            ]);
        }

        if ($progress) {
            $progress(8, 'Please wait loading the file');
        }

        $read = $this->drawingWordPages($path, $keywords, $progress);
        $pages = $read['pages'];

        if (! $read['readable']) {
            $pages = $this->fillEmptyPagesWithOcr($path, $pages, $keywords);
        }

        if ($pages === [] || ! $this->pagesHaveWords($pages)) {
            throw ValidationException::withMessages([
                'document' => 'No door words could be read on these sheets. The section is copied only when those words are visible in the drawing.',
            ]);
        }

        $findings = [];
        $counts = [];

        foreach ($keywords as $keyword) {
            $counts[$keyword] = 0;
        }

        foreach ($pages as $page) {
            if (count($findings) >= 8) {
                break;
            }

            $sheet = $this->sheetLabel($page['words']);
            $location = 'Page '.$page['number'].($sheet !== '' ? ' — Sheet '.$sheet : '');

            foreach ($this->doorSections($page['words'], $keywords, $page['width'], $page['height']) as $section) {
                if (count($findings) >= 8) {
                    break;
                }

                foreach ($section['keywords'] as $keyword) {
                    $counts[$keyword] = ($counts[$keyword] ?? 0) + 1;
                }

                $label = $section['description'] !== '' ? $section['description'] : $section['matched'];

                $findings[] = [
                    'keyword' => implode(', ', $section['keywords']),
                    'matched' => $section['matched'],
                    'match_type' => $section['exact'] ? 'exact' : 'contextual',
                    'page' => $page['number'],
                    'location' => $location,
                    'quote' => $label,
                    'section' => $label,
                    'summary' => 'Copied door section: '.$label.'.',
                    'page_width' => $page['width'],
                    'page_height' => $page['height'],
                    'crop' => $section['crop'],
                    'mark' => [
                        'x' => $section['crop']['x'] + ($section['crop']['w'] / 2),
                        'y' => $section['crop']['y'] + ($section['crop']['h'] / 2),
                    ],
                ];
            }
        }

        $missing = array_values(array_filter(
            $keywords,
            fn (string $keyword): bool => $counts[$keyword] === 0,
        ));

        return [
            'findings' => $findings,
            'counts' => $counts,
            'missing' => $missing,
            'page_count' => count($pages),
        ];
    }

    /**
     * @param  list<string>  $keywords
     * @return array{findings: list<array<string, string>>, counts: array<string, int>, missing: list<string>, page_count: int}
     */
    public function scanUrl(string $url, array $keywords, ?string $title = null, ?callable $progress = null): array
    {
        set_time_limit($progress ? 180 : 90);
        $this->assertPublicUrl($url);

        if ($progress) {
            $progress(12, 'Please wait loading the file');
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'Gateway Addendum Reader'])
                ->get($url);
        } catch (ConnectionException) {
            throw ValidationException::withMessages([
                'source_url' => 'That page could not be reached.',
            ]);
        }

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'source_url' => 'That page did not return readable content.',
            ]);
        }

        $text = $this->plain(strip_tags($response->body()));

        if ($text === '') {
            throw ValidationException::withMessages([
                'source_url' => 'That page has no readable text.',
            ]);
        }

        if ($progress) {
            $progress(70, 'Read 1 of 1 pages');
            $progress(92, 'Checking the pages');
        }

        return $this->scanPages([
            ['location' => 'Web page', 'text' => mb_substr($text, 0, 80000)],
        ], $keywords, $title);
    }

    /**
     * @param  list<array{location: string, text: string}>  $pages
     * @param  list<string>  $keywords
     * @return array{findings: list<array<string, string>>, counts: array<string, int>, missing: list<string>, page_count: int}
     */
    public function scanPages(array $pages, array $keywords, ?string $title = null): array
    {
        $findings = [];
        $counts = [];

        foreach ($keywords as $keyword) {
            $counts[$keyword] = 0;

            foreach ($pages as $page) {
                foreach ($this->matches($page['text'], $keyword) as $match) {
                    if ($counts[$keyword] >= 25) {
                        break 2;
                    }

                    $counts[$keyword]++;
                    $location = $this->location($page['location'], $page['text'], $match['offset'], $match['quote']);
                    $findings[] = [
                        'keyword' => $keyword,
                        'matched' => $match['matched'],
                        'match_type' => $match['exact'] ? 'exact' : 'contextual',
                        'page' => $this->pageNumber($page['location']),
                        'location' => $location,
                        'quote' => $match['quote'],
                        'section' => $this->section($page['text'], $match['offset'], $match['matched']),
                        'summary' => $this->summary($keyword, $match['matched'], $match['exact'], $match['quote']),
                    ];
                }
            }
        }

        $missing = array_values(array_filter(
            $keywords,
            fn (string $keyword): bool => $counts[$keyword] === 0,
        ));

        return (new AddendumRevisionFlags)->apply($pages, [
            'findings' => $findings,
            'counts' => $counts,
            'missing' => $missing,
            'page_count' => count($pages),
        ], $title);
    }

    /**
     * @return list<array{location: string, text: string}>
     */
    private function pagesFromFile(UploadedFile $file, ?callable $progress = null): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([
                'document' => 'The file could not be read.',
            ]);
        }

        try {
            if ($extension === 'pdf') {
                $pages = $this->pdfPages($path, $progress);
            } else {
                if ($progress) {
                    $progress(40, 'Please wait loading the file');
                }

                $pages = [['location' => 'Document', 'text' => $this->plain(strip_tags(BidApplicationText::fromUploadedFile($file)))]];

                if ($progress) {
                    $progress(88, 'Read 1 of 1 pages');
                }
            }
        } catch (Throwable) {
            $pages = [];
        }

        $pages = array_values(array_filter($pages, fn (array $page): bool => trim($page['text']) !== ''));

        if ($pages === []) {
            throw ValidationException::withMessages([
                'document' => 'This file has no readable text. A scanned image needs a text layer.',
            ]);
        }

        return array_slice($pages, 0, 80);
    }

    /**
     * @return list<array{location: string, text: string}>
     */
    private function pdfPages(string $path, ?callable $progress = null): array
    {
        if ($progress) {
            $pages = $this->popplerPagesWithProgress($path, $progress);

            if ($pages !== []) {
                return $pages;
            }
        }

        $pages = $this->popplerPages($path);

        if ($pages !== []) {
            if ($progress) {
                $count = count($pages);
                $progress(88, 'Read '.$count.' of '.$count.' pages');
            }

            return $pages;
        }

        return $this->parserPages($path, $progress);
    }

    /**
     * @return list<array{location: string, text: string}>
     */
    private function popplerPages(string $path): array
    {
        $binary = $this->pdftotextBinary();

        if ($binary === null) {
            return [];
        }

        $process = new Process([$binary, '-enc', 'UTF-8', '-layout', '-q', $path, '-']);
        $process->setTimeout(25);

        try {
            $process->run();
        } catch (Throwable) {
            return [];
        }

        if (! $process->isSuccessful()) {
            return [];
        }

        return $this->pagesFromText($process->getOutput(), 80);
    }

    /**
     * @return list<array{location: string, text: string}>
     */
    private function popplerPagesWithProgress(string $path, callable $progress): array
    {
        $binary = $this->pdftotextBinary();
        $total = $this->knownPdfPageCount($path);

        if ($binary === null || $total === null) {
            return [];
        }

        $limit = min($total, 80);
        $pages = [];

        for ($number = 1; $number <= $limit; $number++) {
            $process = new Process([$binary, '-enc', 'UTF-8', '-layout', '-q', '-f', (string) $number, '-l', (string) $number, $path, '-']);
            $process->setTimeout(8);
            $text = '';

            try {
                $process->run();
                $text = $process->isSuccessful() ? $this->plain($process->getOutput()) : '';
            } catch (Throwable) {
                $text = '';
            }

            if ($text !== '') {
                $pages[] = [
                    'location' => 'Page '.$number,
                    'text' => mb_substr($text, 0, 12000),
                ];
            }

            $progress(8 + (int) round(($number / $limit) * 80), 'Read '.$number.' of '.$limit.' pages');
        }

        return $pages;
    }

    private function knownPdfPageCount(string $path): ?int
    {
        foreach (['/opt/homebrew/bin/pdfinfo', '/usr/bin/pdfinfo', '/usr/local/bin/pdfinfo'] as $binary) {
            if (! is_executable($binary)) {
                continue;
            }

            $process = new Process([$binary, $path]);
            $process->setTimeout(8);

            try {
                $process->run();
            } catch (Throwable) {
                return null;
            }

            if (preg_match('/^Pages:\s+(\d+)/m', $process->getOutput(), $match) === 1 && (int) $match[1] > 0) {
                return (int) $match[1];
            }
        }

        return null;
    }

    /**
     * @return list<array{location: string, text: string}>
     */
    private function parserPages(string $path, ?callable $progress = null): array
    {
        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(500000);
        $pdf = (new Parser([], $config))->parseFile($path);
        $pages = [];
        $started = microtime(true);
        $source = array_values($pdf->getPages());
        $limit = min(count($source), 30);

        foreach ($source as $index => $page) {
            if ($index >= 30 || (microtime(true) - $started) > 20) {
                break;
            }

            $text = $this->plain($page->getText());

            if ($text !== '') {
                $pages[] = [
                    'location' => 'Page '.($index + 1),
                    'text' => mb_substr($text, 0, 12000),
                ];
            }

            if ($progress && $limit > 0) {
                $progress(8 + (int) round((($index + 1) / $limit) * 80), 'Read '.($index + 1).' of '.$limit.' pages');
            }
        }

        return $pages;
    }

    /**
     * @return list<array{location: string, text: string}>
     */
    private function pagesFromText(string $raw, int $limit): array
    {
        $pages = [];

        foreach (preg_split("/\f/", $raw) ?: [] as $index => $chunk) {
            if (count($pages) >= $limit) {
                break;
            }

            $text = $this->plain($chunk);

            if ($text === '') {
                continue;
            }

            $pages[] = [
                'location' => 'Page '.($index + 1),
                'text' => mb_substr($text, 0, 12000),
            ];
        }

        return $pages;
    }

    private function pdftotextBinary(): ?string
    {
        return $this->commandBinary('pdftotext', [
            '/opt/homebrew/bin/pdftotext',
            '/usr/bin/pdftotext',
            '/usr/local/bin/pdftotext',
        ]);
    }

    /**
     * @return list<array{matched: string, exact: bool, quote: string, offset: int}>
     */
    private function matches(string $text, string $keyword): array
    {
        $found = [];

        foreach ($this->patterns($keyword) as $pattern) {

            if (! preg_match_all($pattern, $text, $hits, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($hits[1] as $hit) {
                $quote = $this->quote($text, (int) $hit[1], (string) $hit[0]);
                $key = mb_strtolower($quote).'|'.mb_strtolower((string) $hit[0]);

                if (isset($found[$key])) {
                    continue;
                }

                $found[$key] = [
                    'matched' => (string) $hit[0],
                    'exact' => mb_strtolower((string) $hit[0]) === mb_strtolower($keyword),
                    'quote' => $quote,
                    'offset' => (int) $hit[1],
                ];
            }
        }

        return array_values($found);
    }

    /**
     * Short abbreviations stay whole words. "FR" matches FR, not frame or overhead.
     *
     * @return list<string>
     */
    private function patterns(string $keyword): array
    {
        if (preg_match('/^\d{2}(?:\s+\d{2})+$/', $keyword) === 1) {
            $parts = preg_split('/\s+/', $keyword) ?: [];
            $body = implode('[\s.\-]+', array_map(fn (string $part): string => preg_quote($part, '/'), $parts));

            return ['/(?<![0-9])('.$body.')(?![0-9])/i'];
        }

        $patterns = [];

        foreach ($this->variants($keyword) as $variant) {
            $patterns[] = '/(?<![A-Za-z0-9])('.preg_quote($variant, '/').')(?![A-Za-z0-9])/i';
        }

        return $patterns;
    }

    private function isAbbreviation(string $keyword): bool
    {
        return preg_match('/^[A-Z]{2,4}$/', $keyword) === 1;
    }

    /**
     * @return list<string>
     */
    private function variants(string $keyword): array
    {
        if ($this->isAbbreviation($keyword)) {
            return [$keyword];
        }

        $variants = [$keyword];
        $lower = mb_strtolower($keyword);

        if (! str_contains($lower, ' ')) {
            if (str_ends_with($lower, 'ies')) {
                $variants[] = mb_substr($keyword, 0, -3).'y';
            } elseif (str_ends_with($lower, 's') && ! str_ends_with($lower, 'ss')) {
                $variants[] = mb_substr($keyword, 0, -1);
            } else {
                $variants[] = $keyword.'s';
                if (str_ends_with($lower, 'y')) {
                    $variants[] = mb_substr($keyword, 0, -1).'ies';
                }
            }
        }

        $synonyms = [
            'shall' => ['must', 'is required to', 'will be required to'],
            'contractor' => ['general contractor'],
            'owner' => ['client', 'award authority'],
            'addendum' => ['addenda', 'bulletin'],
            'specification' => ['specifications', 'spec section'],
            'liquidated damages' => ['delay damages', 'ld'],
            'retainage' => ['retention'],
            'warranty' => ['guarantee', 'warranties'],
            'bond' => ['surety', 'performance bond', 'payment bond'],
            'substitution' => ['or equal', 'approved equal'],
        ];

        foreach ($synonyms[$lower] ?? [] as $synonym) {
            $variants[] = $synonym;
        }

        return array_values(array_unique($variants));
    }

    private function quote(string $text, int $offset, string $matched): string
    {
        $start = $offset;
        $end = $offset + strlen($matched);
        $length = strlen($text);

        while ($start > 0 && ! in_array($text[$start - 1], ['.', '!', '?', "\n"], true)) {
            $start--;
            if ($offset - $start > 400) {
                break;
            }
        }

        while ($end < $length && ! in_array($text[$end], ['.', '!', '?', "\n"], true)) {
            $end++;
            if ($end - $offset > 400) {
                break;
            }
        }

        $quote = trim($text[$start] === ' ' ? substr($text, $start, $end - $start) : substr($text, $start, $end - $start));
        $quote = trim($quote, " \t\n\r\0\x0B.");

        if ($quote === '') {
            $quote = $matched;
        }

        if (! str_ends_with($quote, '.') && ! str_ends_with($quote, '!') && ! str_ends_with($quote, '?')) {
            $quote .= '.';
        }

        return mb_substr($quote, 0, 500);
    }

    private function pageNumber(string $location): ?int
    {
        if (preg_match('/\bPage\s+(\d+)\b/i', $location, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    private function section(string $text, int $offset, string $matched): string
    {
        $start = max(0, $offset - 900);
        $end = min(strlen($text), $offset + strlen($matched) + 900);
        $breakBefore = strrpos(substr($text, 0, $start), "\n");

        if ($breakBefore !== false && $start - $breakBefore < 240) {
            $start = $breakBefore + 1;
        }

        $breakAfter = strpos($text, "\n", $end);

        if ($breakAfter !== false && $breakAfter - $end < 240) {
            $end = $breakAfter;
        }

        $section = trim(substr($text, $start, max(0, $end - $start)));

        return mb_substr($section !== '' ? $section : $matched, 0, 1800);
    }

    /**
     * @return list<int>
     */
    public function matchedPages(AddendumReading $reading): array
    {
        $pages = [];

        foreach ($reading->findings ?? [] as $finding) {
            $page = (int) ($finding['page'] ?? 0);

            if ($page < 1 && preg_match('/\bPage\s+(\d+)\b/i', (string) ($finding['location'] ?? ''), $match)) {
                $page = (int) $match[1];
            }

            if ($page < 1) {
                continue;
            }

            $pages[$page] = $page;

            if (count($pages) >= 12) {
                break;
            }
        }

        return array_values($pages);
    }

    public function ensurePageImages(AddendumReading $reading, bool $fresh = false): void
    {
        if ($fresh) {
            $reading->deletePreviews();
        }

        $name = strtolower((string) $reading->document_name);
        $path = (string) $reading->document_path;

        if ($reading->source_kind !== 'file' || ! str_ends_with($name, '.pdf') || $path === '') {
            return;
        }

        $absolute = Storage::disk('local')->path($path);

        if (! is_file($absolute)) {
            return;
        }

        $binary = $this->pdftoppmBinary();
        $directory = Storage::disk('local')->path($reading->previewDirectory());

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return;
        }

        if ($reading->kind === 'drawing') {
            if ($binary !== null) {
                $this->renderDrawingCrops($reading, $absolute, $directory, $binary);
            }

            return;
        }

        foreach ($this->matchedPages($reading) as $page) {
            $target = $directory.'/page-'.$page.'.jpg';
            $marks = $directory.'/page-'.$page.'.json';

            if (! is_file($target)) {
                $this->renderFoundPage($absolute, $page, $target, $binary);
            }

            if (! is_file($marks)) {
                $this->writePageMarks($absolute, $page, $marks, $this->pageTerms($reading, $page));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function pageTerms(AddendumReading $reading, int $page): array
    {
        $terms = [];

        foreach ($reading->findings ?? [] as $finding) {
            $foundPage = (int) ($finding['page'] ?? 0);

            if ($foundPage < 1 && preg_match('/\bPage\s+(\d+)\b/i', (string) ($finding['location'] ?? ''), $match)) {
                $foundPage = (int) $match[1];
            }

            if ($foundPage !== $page) {
                continue;
            }

            foreach (['matched', 'keyword'] as $key) {
                $term = trim((string) ($finding[$key] ?? ''));

                if ($term !== '') {
                    $terms[] = $term;
                }
            }
        }

        return array_values(array_unique($terms));
    }

    /**
     * @param  list<string>  $terms
     */
    private function writePageMarks(string $pdf, int $page, string $jsonPath, array $terms): void
    {
        $binary = $this->pdftotextBinary();

        if ($binary === null || $terms === []) {
            file_put_contents($jsonPath, '[]');

            return;
        }

        $process = new Process([
            $binary,
            '-bbox',
            '-f', (string) $page,
            '-l', (string) $page,
            '-enc', 'UTF-8',
            $pdf,
            '-',
        ]);
        $process->setTimeout(15);

        try {
            $process->run();
        } catch (Throwable) {
            file_put_contents($jsonPath, '[]');

            return;
        }

        $html = $process->getOutput();

        if (! preg_match('/<page width="([\d.]+)" height="([\d.]+)"/', $html, $pageBox)) {
            file_put_contents($jsonPath, '[]');

            return;
        }

        $width = (float) $pageBox[1];
        $height = (float) $pageBox[2];
        $needles = [];

        foreach ($terms as $term) {
            foreach (preg_split('/\s+/u', mb_strtolower($term)) ?: [] as $part) {
                $part = trim($part, ".,;:()[]\"'");

                if (mb_strlen($part) >= 2) {
                    $needles[$part] = true;
                }
            }
        }

        $boxes = [];

        if ($width > 0 && $height > 0 && preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">([^<]*)<\/word>/', $html, $words, PREG_SET_ORDER)) {
            foreach ($words as $word) {
                $label = trim(mb_strtolower(html_entity_decode($word[5], ENT_QUOTES | ENT_HTML5, 'UTF-8')), ".,;:()[]\"'");

                if ($label === '' || ! isset($needles[$label])) {
                    continue;
                }

                $boxes[] = [
                    'x' => round(((float) $word[1]) / $width, 5),
                    'y' => round(((float) $word[2]) / $height, 5),
                    'w' => round(max(0, (float) $word[3] - (float) $word[1]) / $width, 5),
                    'h' => round(max(0, (float) $word[4] - (float) $word[2]) / $height, 5),
                ];

                if (count($boxes) >= 120) {
                    break;
                }
            }
        }

        file_put_contents($jsonPath, json_encode($boxes) ?: '[]');
    }

    /**
     * Read plain text first, then word boxes for the few sheets that mention the keywords.
     *
     * @param  list<string>  $keywords
     * @return array{readable: bool, pages: list<array{number: int, width: float, height: float, words: list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>}>}
     */
    private function drawingWordPages(string $path, array $keywords, ?callable $progress = null): array
    {
        $binary = $this->pdftotextBinary();

        if ($binary === null) {
            return ['readable' => false, 'pages' => []];
        }

        $last = min(max($this->pdfPageCount($path), 1), 40);
        $process = new Process([$binary, '-layout', '-enc', 'UTF-8', '-f', '1', '-l', (string) $last, $path, '-']);
        $process->setTimeout(10);

        try {
            $process->run();
        } catch (Throwable) {
            $output = $process->getOutput();

            if (trim($output) === '') {
                return ['readable' => false, 'pages' => []];
            }
        }

        $output = $process->getOutput();
        $readable = trim($output) !== '';
        $needles = $this->keywordNeedles($keywords);
        $scores = [];

        foreach (preg_split("/\f/", $output) ?: [] as $index => $chunk) {
            $page = $index + 1;

            if ($page > $last) {
                break;
            }

            $haystack = mb_strtolower($chunk);
            $score = 0;

            foreach ($needles as $needle => $weight) {
                if ($needle !== '' && str_contains($haystack, $needle)) {
                    $score += $weight;
                }
            }

            if ($score > 0) {
                $scores[$page] = $score;
            }

            if ($progress) {
                $progress(10 + (int) round(($page / $last) * 50), 'Read '.$page.' of '.$last.' pages');
            }
        }

        arsort($scores);
        $pages = [];
        $chosen = array_slice(array_keys($scores), 0, 4);
        $chosenCount = max(count($chosen), 1);

        foreach ($chosen as $index => $number) {
            if ($progress) {
                $progress(65 + (int) round((($index + 1) / $chosenCount) * 23), 'Read '.($index + 1).' of '.$chosenCount.' pages');
            }

            $page = $this->bboxPage($path, (int) $number);

            if ($page !== null) {
                $pages[] = $page;
            }
        }

        return ['readable' => $readable, 'pages' => $pages];
    }

    /**
     * @param  list<string>  $keywords
     * @return array<string, int>
     */
    private function keywordNeedles(array $keywords): array
    {
        $needles = [];

        foreach ($keywords as $keyword) {
            $lower = mb_strtolower(trim($keyword));

            if ($lower === '') {
                continue;
            }

            $needles[$lower] = str_contains($lower, ' ') ? 5 : 2;

            foreach (DrawingDescriptions::equivalents()[$lower] ?? [] as $extra) {
                $extra = mb_strtolower($extra);
                $needles[$extra] = str_contains($extra, ' ') ? 4 : 2;
            }
        }

        return $needles;
    }

    /**
     * @return array{number: int, width: float, height: float, words: list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>}|null
     */
    private function bboxPage(string $path, int $number): ?array
    {
        $binary = $this->pdftotextBinary();

        if ($binary === null) {
            return null;
        }

        $process = new Process([$binary, '-bbox', '-f', (string) $number, '-l', (string) $number, '-enc', 'UTF-8', $path, '-']);
        $process->setTimeout(6);

        try {
            $process->run();
        } catch (Throwable) {
            return null;
        }

        if (! preg_match('/<page width="([\d.]+)" height="([\d.]+)"[^>]*>(.*?)<\/page>/s', $process->getOutput(), $page)) {
            return null;
        }

        preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">([^<]*)<\/word>/', $page[3], $words, PREG_SET_ORDER);
        $items = [];

        foreach ($words as $word) {
            $text = trim(html_entity_decode($word[5], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($text === '') {
                continue;
            }

            $items[] = [
                'text' => $text,
                'xMin' => (float) $word[1],
                'yMin' => (float) $word[2],
                'xMax' => (float) $word[3],
                'yMax' => (float) $word[4],
            ];
        }

        return [
            'number' => $number,
            'width' => (float) $page[1],
            'height' => (float) $page[2],
            'words' => $items,
        ];
    }

    /**
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @return list<array{matched: string, quote: string, xMin: float, yMin: float, xMax: float, yMax: float}>
     */
    private function drawingHits(array $words, string $keyword): array
    {
        $hits = [];

        foreach ($this->drawingVariants($keyword) as $variant) {
            $parts = preg_split('/\s+/u', trim($variant)) ?: [];
            $parts = array_values(array_filter($parts, fn (string $part): bool => $part !== ''));

            if ($parts === []) {
                continue;
            }

            for ($index = 0; $index <= count($words) - count($parts); $index++) {
                $matched = [];

                foreach ($parts as $offset => $part) {
                    $label = trim($words[$index + $offset]['text'], ".,;:()[]\"'");

                    if (mb_strtolower($label) !== mb_strtolower($part)) {
                        $matched = [];
                        break;
                    }

                    $matched[] = $words[$index + $offset];
                }

                if ($matched === []) {
                    continue;
                }

                $text = implode(' ', array_map(fn (array $word): string => $word['text'], $matched));
                $start = max(0, $index - 8);
                $slice = array_slice($words, $start, count($parts) + 16);
                $quote = trim(implode(' ', array_map(fn (array $word): string => $word['text'], $slice)));
                $key = mb_strtolower($text).'|'.$index;

                if (isset($hits[$key])) {
                    continue;
                }

                $hits[$key] = [
                    'matched' => $text,
                    'quote' => mb_substr($quote, 0, 500),
                    'xMin' => min(array_column($matched, 'xMin')),
                    'yMin' => min(array_column($matched, 'yMin')),
                    'xMax' => max(array_column($matched, 'xMax')),
                    'yMax' => max(array_column($matched, 'yMax')),
                ];
            }
        }

        return array_values($hits);
    }

    /**
     * @return list<string>
     */
    private function drawingVariants(string $keyword): array
    {
        $variants = $this->variants($keyword);
        $extra = DrawingDescriptions::equivalents()[mb_strtolower($keyword)] ?? [];

        return array_values(array_unique([...$variants, ...$extra]));
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     */
    private function sameSpot(array $findings, int $page, float $x, float $y): bool
    {
        foreach ($findings as $finding) {
            $mark = $finding['mark'] ?? null;

            if ((int) ($finding['page'] ?? 0) !== $page || ! is_array($mark)) {
                continue;
            }

            $dx = $x - (float) $mark['x'];
            $dy = $y - (float) $mark['y'];

            if (($dx * $dx) + ($dy * $dy) < 48 * 48) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{text: string}>  $words
     */
    private function sheetLabel(array $words): string
    {
        $text = implode(' ', array_map(fn (array $word): string => $word['text'], $words));

        if (preg_match('/\b(?:sheet|dwg)\s*[:#-]?\s*([A-Z]{1,3}-?\d{1,4}(?:\.\d+)?)/i', $text, $match)) {
            return strtoupper($match[1]);
        }

        if (preg_match('/\b([A-Z]{1,2}-\d{2,4})\b/', $text, $match)) {
            return $match[1];
        }

        return '';
    }

    /**
     * Group a door detail into one section: the drawing plus the callouts around it.
     *
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  list<string>  $keywords
     * @return list<array{keywords: list<string>, matched: string, description: string, exact: bool, crop: array{x: int, y: int, w: int, h: int}}>
     */
    private function doorSections(array $words, array $keywords, float $pageW, float $pageH): array
    {
        $groups = $this->clusterPieces($this->sectionPieces($words, $keywords));
        $preferred = array_values(array_filter(
            $groups,
            fn (array $group): bool => $group['namesCount'] >= 2 || $group['phrase'],
        ));

        if ($preferred !== []) {
            $groups = $preferred;
        }

        usort($groups, fn (array $left, array $right): int => [$right['namesCount'], $left['area']] <=> [$left['namesCount'], $right['area']]);
        $sections = [];

        foreach (array_slice($groups, 0, 4) as $group) {
            $box = $group['box'];
            $width = $box['xMax'] - $box['xMin'];
            $height = $box['yMax'] - $box['yMin'];
            $padX = max(28, (220 - $width) / 2);
            $padY = max(28, (180 - $height) / 2);
            $crop = $this->limitCrop($this->fittedCrop(
                $box['xMin'] - $padX,
                $box['yMin'] - $padY - 16,
                $width + ($padX * 2),
                $height + ($padY * 2) + 16,
                $pageW,
                $pageH,
            ), 640, 520, $pageW, $pageH);

            $sections[] = [
                'keywords' => array_values($group['names']),
                'matched' => $group['matched'],
                'description' => $this->sectionTitle($words, [
                    'xMin' => $crop['x'],
                    'yMin' => $crop['y'],
                    'xMax' => $crop['x'] + $crop['w'],
                    'yMax' => $crop['y'] + min(40, $crop['h']),
                ]),
                'exact' => $group['exact'],
                'crop' => $crop,
            ];
        }

        return $sections;
    }

    /**
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  list<string>  $keywords
     * @return list<array{keyword: string, hit: array{matched: string, xMin: float, yMin: float, xMax: float, yMax: float}}>
     */
    private function sectionPieces(array $words, array $keywords): array
    {
        $lookup = [];

        foreach ($words as $index => $word) {
            $label = mb_strtolower(trim($word['text'], ".,;:()[]\"'"));

            if ($label !== '') {
                $lookup[$label][] = $index;
            }
        }

        $pieces = [];

        foreach ($keywords as $keyword) {
            $found = 0;

            foreach ($this->drawingVariants($keyword) as $variant) {
                $parts = array_values(array_filter(
                    preg_split('/\s+/u', trim($variant)) ?: [],
                    fn (string $part): bool => $part !== '',
                ));
                $first = mb_strtolower($parts[0] ?? '');

                if ($first === '') {
                    continue;
                }

                foreach ($lookup[$first] ?? [] as $index) {
                    $hit = $this->matchPartsAt($words, $index, $parts);

                    if ($hit === null) {
                        continue;
                    }

                    $pieces[] = ['keyword' => $keyword, 'hit' => $hit];
                    $found++;

                    if ($found >= 8) {
                        break 2;
                    }

                    if (count($pieces) >= 60) {
                        return $pieces;
                    }
                }
            }
        }

        return $pieces;
    }

    /**
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  list<string>  $parts
     * @return array{matched: string, xMin: float, yMin: float, xMax: float, yMax: float}|null
     */
    private function matchPartsAt(array $words, int $index, array $parts): ?array
    {
        $matched = [];

        foreach ($parts as $offset => $part) {
            $word = $words[$index + $offset] ?? null;

            if ($word === null || mb_strtolower(trim($word['text'], ".,;:()[]\"'")) !== mb_strtolower($part)) {
                return null;
            }

            if ($offset > 0) {
                $previous = $matched[$offset - 1];
                $gap = $word['xMin'] - $previous['xMax'];
                $sameLine = abs($word['yMin'] - $previous['yMin']) < 8;

                if (! $sameLine || $gap > 40 || $gap < -4) {
                    return null;
                }
            }

            $matched[] = $word;
        }

        return [
            'matched' => implode(' ', array_map(fn (array $word): string => $word['text'], $matched)),
            'xMin' => min(array_column($matched, 'xMin')),
            'yMin' => min(array_column($matched, 'yMin')),
            'xMax' => max(array_column($matched, 'xMax')),
            'yMax' => max(array_column($matched, 'yMax')),
        ];
    }

    /**
     * @param  list<array{keyword: string, hit: array{matched: string, xMin: float, yMin: float, xMax: float, yMax: float}}>  $pieces
     * @return list<array{box: array{xMin: float, yMin: float, xMax: float, yMax: float}, names: array<string, string>, namesCount: int, phrase: bool, matched: string, exact: bool, area: float}>
     */
    private function clusterPieces(array $pieces): array
    {
        $groups = [];
        $used = [];

        foreach ($pieces as $index => $piece) {
            if (isset($used[$index])) {
                continue;
            }

            $used[$index] = true;
            $members = [$piece];
            $box = $this->hitBox($piece['hit']);
            $open = [$index];

            while ($open !== []) {
                $current = array_pop($open);

                foreach ($pieces as $otherIndex => $other) {
                    if (isset($used[$otherIndex])) {
                        continue;
                    }

                    $otherBox = $this->hitBox($other['hit']);

                    if (! $this->boxesTouch($this->hitBox($pieces[$current]['hit']), $otherBox, 140)) {
                        continue;
                    }

                    $next = $this->unionBox($box, $otherBox);

                    if (($next['xMax'] - $next['xMin']) > 640 || ($next['yMax'] - $next['yMin']) > 520) {
                        continue;
                    }

                    $used[$otherIndex] = true;
                    $members[] = $other;
                    $box = $next;
                    $open[] = $otherIndex;
                }
            }

            $names = [];
            $matched = '';
            $exact = false;
            $phrase = false;

            foreach ($members as $member) {
                $names[mb_strtolower($member['keyword'])] = $member['keyword'];
                $phrase = $phrase || str_contains($member['keyword'], ' ');

                if ($matched === '' || mb_strtolower($member['hit']['matched']) === mb_strtolower($member['keyword'])) {
                    $matched = $member['hit']['matched'];
                    $exact = mb_strtolower($member['hit']['matched']) === mb_strtolower($member['keyword']);
                }
            }

            $groups[] = [
                'box' => $box,
                'names' => $names,
                'namesCount' => count($names),
                'phrase' => $phrase,
                'matched' => $matched,
                'exact' => $exact,
                'area' => ($box['xMax'] - $box['xMin']) * ($box['yMax'] - $box['yMin']),
            ];
        }

        return $groups;
    }

    /**
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $hit
     * @return array{xMin: float, yMin: float, xMax: float, yMax: float}
     */
    private function hitBox(array $hit): array
    {
        return [
            'xMin' => $hit['xMin'],
            'yMin' => $hit['yMin'],
            'xMax' => $hit['xMax'],
            'yMax' => $hit['yMax'],
        ];
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int}  $crop
     * @return array{x: int, y: int, w: int, h: int}
     */
    private function limitCrop(array $crop, int $maxW, int $maxH, float $pageW, float $pageH): array
    {
        $width = min($crop['w'], $maxW);
        $height = min($crop['h'], $maxH);

        return $this->fittedCrop(
            $crop['x'] + (($crop['w'] - $width) / 2),
            $crop['y'] + (($crop['h'] - $height) / 2),
            $width,
            $height,
            $pageW,
            $pageH,
        );
    }

    /**
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $seed
     * @return array{xMin: float, yMin: float, xMax: float, yMax: float}
     */
    private function growSection(array $words, array $seed, float $pageW, float $pageH): array
    {
        $box = $seed;
        $maxW = min($pageW, 560);
        $maxH = min($pageH, 720);

        for ($pass = 0; $pass < 24; $pass++) {
            $added = false;

            foreach ($words as $word) {
                if (! $this->nearBox($word, $box, 78)) {
                    continue;
                }

                $next = $this->unionBox($box, $word);

                if (($next['xMax'] - $next['xMin']) > $maxW || ($next['yMax'] - $next['yMin']) > $maxH) {
                    continue;
                }

                if ($next !== $box) {
                    $box = $next;
                    $added = true;
                }
            }

            if (! $added) {
                break;
            }
        }

        return $box;
    }

    /**
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $word
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $box
     */
    private function nearBox(array $word, array $box, float $gap): bool
    {
        $dx = 0.0;
        $dy = 0.0;

        if ($word['xMax'] < $box['xMin']) {
            $dx = $box['xMin'] - $word['xMax'];
        } elseif ($word['xMin'] > $box['xMax']) {
            $dx = $word['xMin'] - $box['xMax'];
        }

        if ($word['yMax'] < $box['yMin']) {
            $dy = $box['yMin'] - $word['yMax'];
        } elseif ($word['yMin'] > $box['yMax']) {
            $dy = $word['yMin'] - $box['yMax'];
        }

        return $dx <= $gap && $dy <= $gap;
    }

    /**
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $left
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $right
     */
    private function boxesTouch(array $left, array $right, float $gap): bool
    {
        return $left['xMin'] <= $right['xMax'] + $gap
            && $right['xMin'] <= $left['xMax'] + $gap
            && $left['yMin'] <= $right['yMax'] + $gap
            && $right['yMin'] <= $left['yMax'] + $gap;
    }

    /**
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $left
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $right
     * @return array{xMin: float, yMin: float, xMax: float, yMax: float}
     */
    private function unionBox(array $left, array $right): array
    {
        return [
            'xMin' => min($left['xMin'], $right['xMin']),
            'yMin' => min($left['yMin'], $right['yMin']),
            'xMax' => max($left['xMax'], $right['xMax']),
            'yMax' => max($left['yMax'], $right['yMax']),
        ];
    }

    /**
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $box
     */
    private function sectionTitle(array $words, array $box): string
    {
        $lines = [];

        foreach ($words as $word) {
            if ($word['yMin'] > $box['yMin'] + 26 || $word['xMax'] < $box['xMin'] || $word['xMin'] > $box['xMax']) {
                continue;
            }

            $key = (int) round($word['yMin'] / 3);
            $lines[$key]['words'][] = $word;
            $lines[$key]['width'] = ($lines[$key]['width'] ?? 0) + ($word['xMax'] - $word['xMin']);
        }

        if ($lines === []) {
            return '';
        }

        uasort($lines, fn (array $left, array $right): int => $right['width'] <=> $left['width']);
        $line = array_shift($lines)['words'];
        usort($line, fn (array $left, array $right): int => $left['xMin'] <=> $right['xMin']);

        return trim(implode(' ', array_map(fn (array $word): string => $word['text'], $line)));
    }

    /**
     * Copy the drawing next to the caption. The caption stays out of the image.
     *
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  array{quote: string, xMin: float, yMin: float, xMax: float, yMax: float}  $hit
     * @return array{crop: array{x: int, y: int, w: int, h: int}, description: string, markX: float, markY: float}
     */
    private function figureBesideDescription(array $words, array $hit, float $pageW, float $pageH): array
    {
        $block = $this->captionWords($words, $hit);
        $description = $this->captionText($block);

        if ($description === '') {
            $description = $hit['quote'];
        }

        $top = min(array_column($block, 'yMin'));
        $bottom = max(array_column($block, 'yMax'));
        $left = min(array_column($block, 'xMin'));
        $right = max(array_column($block, 'xMax'));
        $crop = $this->openFigure($words, $top, $bottom, $left, $right, $pageW, $pageH);

        return [
            'crop' => $crop,
            'description' => mb_substr($description, 0, 500),
            'markX' => $crop['x'] + ($crop['w'] / 2),
            'markY' => $crop['y'] + ($crop['h'] / 2),
        ];
    }

    /**
     * @param  list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @param  array{xMin: float, yMin: float, xMax: float, yMax: float}  $hit
     * @return list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>
     */
    private function captionWords(array $words, array $hit): array
    {
        $line = [];

        foreach ($words as $index => $word) {
            $overlaps = $word['yMax'] >= $hit['yMin'] - 2 && $word['yMin'] <= $hit['yMax'] + 2;

            if ($overlaps) {
                $line[$index] = $word;
            }
        }

        if ($line === []) {
            $line[] = [
                'text' => '',
                'xMin' => $hit['xMin'],
                'yMin' => $hit['yMin'],
                'xMax' => $hit['xMax'],
                'yMax' => $hit['yMax'],
            ];
        }

        for ($pass = 0; $pass < 3; $pass++) {
            $top = min(array_column($line, 'yMin'));
            $bottom = max(array_column($line, 'yMax'));
            $left = min(array_column($line, 'xMin'));
            $right = max(array_column($line, 'xMax'));

            if (($bottom - $top) > 64) {
                break;
            }

            foreach ($words as $index => $word) {
                if (isset($line[$index])) {
                    continue;
                }

                $close = $word['yMax'] >= $top - 14 && $word['yMin'] <= $bottom + 14;
                $across = $word['xMax'] >= $left - 8 && $word['xMin'] <= $right + 8;

                if ($close && $across) {
                    $line[$index] = $word;
                }
            }
        }

        $top = min(array_column($line, 'yMin'));
        $bottom = max(array_column($line, 'yMax'));

        if (($bottom - $top) > 72) {
            $mid = ($hit['yMin'] + $hit['yMax']) / 2;
            $line = array_filter(
                $line,
                fn (array $word): bool => abs((($word['yMin'] + $word['yMax']) / 2) - $mid) <= 36,
            );
        }

        ksort($line);

        return array_values($line);
    }

    /**
     * @param  list<array{text: string, yMin: float, xMin: float}>  $words
     */
    private function captionText(array $words): string
    {
        $sorted = $words;
        usort($sorted, function (array $left, array $right): int {
            $dy = $left['yMin'] <=> $right['yMin'];

            return $dy !== 0 ? $dy : $left['xMin'] <=> $right['xMin'];
        });

        $text = trim(implode(' ', array_map(fn (array $word): string => $word['text'], $sorted)));

        return trim($text);
    }

    /**
     * @param  list<array{xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @return array{x: int, y: int, w: int, h: int}
     */
    private function openFigure(array $words, float $top, float $bottom, float $left, float $right, float $pageW, float $pageH): array
    {
        $above = $this->clearGap($words, 'above', $top, $bottom, $left, $right, $pageW, $pageH);

        if ($above !== null) {
            return $above;
        }

        $ranked = [
            ['crop' => $this->clearGap($words, 'below', $top, $bottom, $left, $right, $pageW, $pageH), 'weight' => 1.0],
            ['crop' => $this->clearGap($words, 'left', $top, $bottom, $left, $right, $pageW, $pageH), 'weight' => 0.9],
            ['crop' => $this->clearGap($words, 'right', $top, $bottom, $left, $right, $pageW, $pageH), 'weight' => 0.9],
        ];
        $options = array_values(array_filter($ranked, fn (array $option): bool => is_array($option['crop'])));

        if ($options === []) {
            return $this->fittedCrop(max(0, $left - 12), max(0, $top - 200), max(160, $right - $left + 24), 180, $pageW, $pageH);
        }

        usort($options, function (array $leftOption, array $rightOption): int {
            $leftArea = $leftOption['crop']['w'] * $leftOption['crop']['h'] * $leftOption['weight'];
            $rightArea = $rightOption['crop']['w'] * $rightOption['crop']['h'] * $rightOption['weight'];

            return $rightArea <=> $leftArea;
        });

        return $options[0]['crop'];
    }

    /**
     * @param  list<array{xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     * @return array{x: int, y: int, w: int, h: int}|null
     */
    private function clearGap(array $words, string $side, float $top, float $bottom, float $left, float $right, float $pageW, float $pageH): ?array
    {
        $width = max(200, $right - $left + 48);
        $x = max(0, (($left + $right) / 2) - ($width / 2));

        if ($side === 'above') {
            $edge = $top - 6;
            $title = $this->neighboringTitle($words, 'above', $top, $bottom, $left, $right);
            $y = $title === null ? max(0, $edge - 250) : $title + 4;
            $h = $edge - $y;

            if ($h > 280) {
                $h = 250;
                $y = max(0, $edge - $h);
            }

            if ($h < 70) {
                return null;
            }

            return $this->fittedCrop($x, $y, $width, $h, $pageW, $pageH);
        }

        if ($side === 'below') {
            $y = $bottom + 6;
            $title = $this->neighboringTitle($words, 'below', $top, $bottom, $left, $right);
            $edge = $title === null ? min($pageH, $y + 250) : $title - 4;
            $h = $edge - $y;

            if ($h > 280) {
                $h = 250;
            }

            if ($h < 70) {
                return null;
            }

            return $this->fittedCrop($x, $y, $width, $h, $pageW, $pageH);
        }

        if ($side === 'left') {
            $edge = $left - 6;
            $x = max(0, $edge - 230);
            $w = $edge - $x;

            if ($w < 70) {
                return null;
            }

            return $this->fittedCrop($x, max(0, $top - 210), min(240, $w), 230, $pageW, $pageH);
        }

        $x = $right + 6;
        $w = min(230, $pageW - $x);

        if ($w < 70) {
            return null;
        }

        return $this->fittedCrop($x, max(0, $top - 210), $w, 230, $pageW, $pageH);
    }

    /**
     * The next caption in this column. Short dimension notes stay inside the drawing.
     *
     * @param  list<array{text?: string, xMin: float, yMin: float, xMax: float, yMax: float}>  $words
     */
    private function neighboringTitle(array $words, string $side, float $top, float $bottom, float $left, float $right): ?float
    {
        $lines = [];

        foreach ($words as $word) {
            $inside = $word['xMax'] >= $left - 2 && $word['xMin'] <= $right + 2 && $word['yMax'] >= $top - 2 && $word['yMin'] <= $bottom + 2;
            $width = $word['xMax'] - $word['xMin'];

            if ($inside || $width < 28) {
                continue;
            }

            $overlaps = $word['xMax'] >= $left - 20 && $word['xMin'] <= $right + 20;

            if (! $overlaps) {
                continue;
            }

            if ($side === 'above' && $word['yMax'] > $top - 36) {
                continue;
            }

            if ($side === 'below' && $word['yMin'] < $bottom + 36) {
                continue;
            }

            $placed = false;

            foreach ($lines as &$line) {
                if (abs($line['y'] - $word['yMin']) <= 6 && $word['xMin'] <= $line['xMax'] + 14 && $word['xMax'] >= $line['xMin'] - 14) {
                    $line['xMin'] = min($line['xMin'], $word['xMin']);
                    $line['xMax'] = max($line['xMax'], $word['xMax']);
                    $line['edge'] = $side === 'above' ? max($line['edge'], $word['yMax']) : min($line['edge'], $word['yMin']);
                    $placed = true;
                    break;
                }
            }
            unset($line);

            if (! $placed) {
                $lines[] = [
                    'y' => $word['yMin'],
                    'xMin' => $word['xMin'],
                    'xMax' => $word['xMax'],
                    'edge' => $side === 'above' ? $word['yMax'] : $word['yMin'],
                ];
            }
        }

        $edge = null;

        foreach ($lines as $line) {
            if (($line['xMax'] - $line['xMin']) < 70) {
                continue;
            }

            if ($side === 'above' && ($edge === null || $line['edge'] > $edge)) {
                $edge = $line['edge'];
            }

            if ($side === 'below' && ($edge === null || $line['edge'] < $edge)) {
                $edge = $line['edge'];
            }
        }

        return $edge;
    }

    /**
     * @return array{x: int, y: int, w: int, h: int}
     */
    private function fittedCrop(float $x, float $y, float $w, float $h, float $pageW, float $pageH): array
    {
        $x = max(0, min($x, max(0, $pageW - 40)));
        $y = max(0, min($y, max(0, $pageH - 40)));
        $w = min($pageW - $x, max(40, $w));
        $h = min($pageH - $y, max(40, $h));

        return [
            'x' => (int) round($x),
            'y' => (int) round($y),
            'w' => (int) round($w),
            'h' => (int) round($h),
        ];
    }

    private function renderDrawingCrops(AddendumReading $reading, string $pdf, string $directory, string $binary): void
    {
        $pages = [];

        foreach (array_values($reading->findings ?? []) as $index => $finding) {
            $crop = $finding['crop'] ?? null;

            if (! is_array($crop) || $index >= 8) {
                continue;
            }

            $page = max(1, (int) ($finding['page'] ?? 1));
            $pages[$page][] = [
                'index' => $index,
                'crop' => $crop,
                'page_width' => (float) ($finding['page_width'] ?? 0),
            ];
        }

        foreach ($pages as $page => $items) {
            $pending = array_values(array_filter(
                $items,
                fn (array $item): bool => ! is_file($directory.'/crop-'.$item['index'].'.jpg'),
            ));

            if ($pending === []) {
                continue;
            }

            $scale = $this->rasterScale((float) ($pending[0]['page_width'] ?? 0));
            $dpi = max(72, (int) round($scale * 72));
            $source = $directory.'/source-'.$page.'.png';
            $this->renderPagePng($pdf, $directory, $page, $binary, $dpi);

            if (is_file($source) && class_exists(\Imagick::class) && $this->cropSectionsWithImagick($source, $directory, $pending, $scale)) {
                @unlink($source);

                continue;
            }

            foreach ($pending as $item) {
                $this->renderOneCrop($pdf, $directory, $page, $item['index'], $item['crop'], $binary, $scale);
            }

            @unlink($source);
        }
    }

    private function rasterScale(float $pageW): float
    {
        $dpi = 120.0;

        if ($pageW > 0 && $pageW * ($dpi / 72) > 2000) {
            $dpi = max(72.0, (2000 / $pageW) * 72);
        }

        return $dpi / 72;
    }

    /**
     * @param  list<array{index: int, crop: array{x: int, y: int, w: int, h: int}}>  $items
     */
    private function cropSectionsWithImagick(string $source, string $directory, array $items, float $scale): bool
    {
        try {
            $image = new \Imagick($source);
            $image->setImageBackgroundColor('white');
            $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
        } catch (Throwable) {
            return false;
        }

        $width = $image->getImageWidth();
        $height = $image->getImageHeight();

        foreach ($items as $item) {
            $target = $directory.'/crop-'.$item['index'].'.jpg';

            if (is_file($target)) {
                continue;
            }

            $crop = $item['crop'];
            $x = max(0, (int) round($crop['x'] * $scale));
            $y = max(0, (int) round($crop['y'] * $scale));
            $w = min($width - $x, max(1, (int) round($crop['w'] * $scale)));
            $h = min($height - $y, max(1, (int) round($crop['h'] * $scale)));

            if ($w < 1 || $h < 1) {
                continue;
            }

            $copy = clone $image;
            $copy->cropImage($w, $h, $x, $y);
            $copy->setImagePage(0, 0, 0, 0);
            $copy->setImageFormat('jpeg');
            $copy->setImageCompressionQuality(85);
            $copy->writeImage($target);
            $copy->clear();
        }

        $image->clear();

        return true;
    }

    private function renderPagePng(string $pdf, string $directory, int $page, string $pdftoppm, int $dpi = 96): void
    {
        $cairo = $this->pdftocairoBinary();
        $tool = $cairo ?? $pdftoppm;
        $process = new Process([
            $tool,
            '-png',
            '-r', (string) $dpi,
            '-f', (string) $page,
            '-l', (string) $page,
            '-singlefile',
            $pdf,
            $directory.'/source-'.$page,
        ]);
        $process->setTimeout(10);

        try {
            $process->run();
        } catch (Throwable) {
            return;
        }
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int}  $crop
     */
    private function renderOneCrop(string $pdf, string $directory, int $page, int $index, array $crop, string $binary, float $scale): void
    {
        $target = $directory.'/crop-'.$index.'.jpg';

        if (is_file($target)) {
            return;
        }

        $process = new Process([
            $binary,
            '-f', (string) $page,
            '-l', (string) $page,
            '-jpeg',
            '-r', (string) max(72, (int) round($scale * 72)),
            '-x', (string) (int) round($crop['x'] * $scale),
            '-y', (string) (int) round($crop['y'] * $scale),
            '-W', (string) (int) round($crop['w'] * $scale),
            '-H', (string) (int) round($crop['h'] * $scale),
            '-singlefile',
            $pdf,
            $directory.'/crop-'.$index,
        ]);
        $process->setTimeout(8);

        try {
            $process->run();
        } catch (Throwable) {
            return;
        }
    }

    private function pdfPageCount(string $path): int
    {
        foreach (['/opt/homebrew/bin/pdfinfo', '/usr/bin/pdfinfo', '/usr/local/bin/pdfinfo'] as $binary) {
            if (! is_executable($binary)) {
                continue;
            }

            $process = new Process([$binary, $path]);
            $process->setTimeout(8);

            try {
                $process->run();
            } catch (Throwable) {
                return 1;
            }

            if (preg_match('/^Pages:\s+(\d+)/m', $process->getOutput(), $match)) {
                return (int) $match[1];
            }
        }

        return 1;
    }

    private function renderFoundPage(string $pdf, int $page, string $target, ?string $pdftoppm): void
    {
        if ($pdftoppm !== null) {
            $this->runPageRender([
                $pdftoppm,
                '-f', (string) $page,
                '-l', (string) $page,
                '-jpeg',
                '-r', '130',
                '-singlefile',
                $pdf,
                substr($target, 0, -4),
            ]);
        }

        if (is_file($target)) {
            return;
        }

        $cairo = $this->pdftocairoBinary();

        if ($cairo !== null) {
            $this->runPageRender([
                $cairo,
                '-jpeg',
                '-r', '130',
                '-f', (string) $page,
                '-l', (string) $page,
                '-singlefile',
                $pdf,
                substr($target, 0, -4),
            ]);
        }

        if (is_file($target)) {
            return;
        }

        $ghostscript = $this->commandBinary('gs', ['/usr/bin/gs', '/usr/local/bin/gs', '/opt/homebrew/bin/gs']);

        if ($ghostscript !== null) {
            $this->runPageRender([
                $ghostscript,
                '-q',
                '-dSAFER',
                '-dBATCH',
                '-dNOPAUSE',
                '-sDEVICE=jpeg',
                '-dJPEGQ=82',
                '-r130',
                '-dFirstPage='.$page,
                '-dLastPage='.$page,
                '-sOutputFile='.$target,
                $pdf,
            ]);
        }

        if (is_file($target)) {
            return;
        }

        $this->renderPageWithImagick($pdf, $page, $target);
    }

    /**
     * @param  list<string>  $command
     */
    private function runPageRender(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(25);

        try {
            $process->run();
        } catch (Throwable) {
            return;
        }
    }

    private function renderPageWithImagick(string $pdf, int $page, string $target): void
    {
        if (! class_exists(\Imagick::class)) {
            return;
        }

        try {
            $image = new \Imagick;
            $image->setResolution(130, 130);
            $image->readImage($pdf.'['.($page - 1).']');
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(82);
            $image->writeImage($target);
            $image->clear();
        } catch (Throwable) {
            return;
        }
    }

    private function pdftoppmBinary(): ?string
    {
        return $this->commandBinary('pdftoppm', [
            '/opt/homebrew/bin/pdftoppm',
            '/usr/bin/pdftoppm',
            '/usr/local/bin/pdftoppm',
        ]);
    }

    /**
     * @param  list<string>  $paths
     */
    private function commandBinary(string $name, array $paths): ?string
    {
        foreach ($paths as $path) {
            if (@is_executable($path)) {
                return $path;
            }
        }

        try {
            $process = new Process(['sh', '-c', 'command -v '.escapeshellarg($name)]);
            $process->setTimeout(3);
            $process->run();
            $found = trim($process->getOutput());
        } catch (Throwable) {
            return null;
        }

        if ($found === '' || str_contains($found, "\n") || ! str_ends_with($found, '/'.$name)) {
            return null;
        }

        return $found;
    }

    /**
     * @param  list<array{number: int, width: float, height: float, words: list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>}>  $pages
     * @param  list<string>  $keywords
     * @return list<array{number: int, width: float, height: float, words: list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>}>
     */
    private function fillEmptyPagesWithOcr(string $path, array $pages, array $keywords = []): array
    {
        if ($this->tesseractBinary() === null) {
            return $pages;
        }

        if ($this->pagesHaveWords($pages)) {
            return $pages;
        }

        if ($pages === []) {
            $size = $this->pdfPageSize($path);
            $count = min(max($this->pdfPageCount($path), 1), 2);

            for ($number = 1; $number <= $count; $number++) {
                $pages[] = [
                    'number' => $number,
                    'width' => $size['width'],
                    'height' => $size['height'],
                    'words' => [],
                ];
            }
        }

        $attempts = 0;

        foreach ($pages as $index => $page) {
            if ($page['words'] !== [] || $attempts >= 2) {
                continue;
            }

            $attempts++;
            $pages[$index]['words'] = $this->ocrPdfPage($path, $page['number'], $page['width'], $page['height']);

            if ($keywords !== [] && $pages[$index]['words'] !== [] && $this->doorSections($pages[$index]['words'], $keywords, $page['width'], $page['height']) !== []) {
                break;
            }
        }

        return $pages;
    }

    /**
     * @param  list<array{words: list<mixed>}>  $pages
     */
    private function pagesHaveWords(array $pages): bool
    {
        foreach ($pages as $page) {
            if ($page['words'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>
     */
    private function ocrPdfPage(string $pdf, int $page, float $pageW, float $pageH): array
    {
        $directory = sys_get_temp_dir().'/gateway-ocr-'.bin2hex(random_bytes(4));

        if (! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return [];
        }

        $binary = $this->pdftocairoBinary() ?? $this->pdftoppmBinary();

        if ($binary === null) {
            @rmdir($directory);

            return [];
        }

        $this->renderPagePng($pdf, $directory, $page, $binary);
        $png = $directory.'/source-'.$page.'.png';
        $size = is_file($png) ? @getimagesize($png) : false;
        $words = is_file($png) && is_array($size)
            ? $this->ocrWordBoxes($png, $pageW, $pageH, (int) $size[0], (int) $size[1])
            : [];

        @unlink($png);
        @rmdir($directory);

        return $words;
    }

    /**
     * @return list<array{text: string, xMin: float, yMin: float, xMax: float, yMax: float}>
     */
    private function ocrWordBoxes(string $image, float $pageW, float $pageH, int $pixelW, int $pixelH): array
    {
        $binary = $this->tesseractBinary();

        if ($binary === null || $pixelW < 1 || $pixelH < 1) {
            return [];
        }

        $process = new Process([$binary, $image, 'stdout', '--psm', '6', '-l', 'eng', 'tsv']);
        $process->setTimeout(12);

        try {
            $process->run();
        } catch (Throwable) {
            return [];
        }

        $lines = preg_split('/\R/', $process->getOutput()) ?: [];
        array_shift($lines);
        $words = [];
        $scaleX = $pageW / $pixelW;
        $scaleY = $pageH / $pixelH;

        foreach ($lines as $line) {
            $cols = str_getcsv($line, "\t");

            if ((int) ($cols[0] ?? 0) !== 5 || (float) ($cols[10] ?? 0) < 40) {
                continue;
            }

            $text = trim((string) ($cols[11] ?? ''));

            if ($text === '') {
                continue;
            }

            $left = (float) ($cols[6] ?? 0);
            $top = (float) ($cols[7] ?? 0);
            $width = (float) ($cols[8] ?? 0);
            $height = (float) ($cols[9] ?? 0);
            $words[] = [
                'text' => $text,
                'xMin' => $left * $scaleX,
                'yMin' => $top * $scaleY,
                'xMax' => ($left + $width) * $scaleX,
                'yMax' => ($top + $height) * $scaleY,
            ];
        }

        return $words;
    }

    /**
     * @param  list<string>  $terms
     */
    private function imageHasAllTerms(string $image, array $terms): bool
    {
        $terms = array_values(array_filter(array_map(trim(...), $terms), fn (string $term): bool => $term !== ''));

        if ($terms === []) {
            return true;
        }

        $binary = $this->tesseractBinary();

        if ($binary === null) {
            return true;
        }

        $process = new Process([$binary, $image, 'stdout', '--psm', '6', '-l', 'eng']);
        $process->setTimeout(25);

        try {
            $process->run();
        } catch (Throwable) {
            return true;
        }

        $text = mb_strtolower($process->getOutput());

        foreach ($terms as $term) {
            if (! $this->textHasTerm($text, $term)) {
                return false;
            }
        }

        return true;
    }

    private function textHasTerm(string $haystack, string $term): bool
    {
        $term = mb_strtolower(trim($term));

        if ($term === '') {
            return true;
        }

        if (str_contains($haystack, $term)) {
            return true;
        }

        $parts = preg_split('/\s+/u', $term) ?: [];

        foreach ($parts as $part) {
            $part = trim($part, ".,;:()[]\"'");

            if (mb_strlen($part) < 3) {
                continue;
            }

            $stem = str_ends_with($part, 's') ? mb_substr($part, 0, -1) : $part;

            if (! str_contains($haystack, $part) && ! str_contains($haystack, $stem)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int}  $crop
     * @param  list<array{hit: array{xMin: float, yMin: float, xMax: float, yMax: float}}>  $pieces
     * @return array{x: int, y: int, w: int, h: int}
     */
    private function encloseHits(array $crop, array $pieces, float $pageW, float $pageH): array
    {
        $x1 = (float) $crop['x'];
        $y1 = (float) $crop['y'];
        $x2 = $x1 + $crop['w'];
        $y2 = $y1 + $crop['h'];

        foreach ($pieces as $piece) {
            $hit = $piece['hit'];
            $x1 = min($x1, $hit['xMin'] - 12);
            $y1 = min($y1, $hit['yMin'] - 12);
            $x2 = max($x2, $hit['xMax'] + 12);
            $y2 = max($y2, $hit['yMax'] + 12);
        }

        return $this->fittedCrop($x1, $y1, $x2 - $x1, $y2 - $y1, $pageW, $pageH);
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int}  $crop
     * @return array{x: int, y: int, w: int, h: int}
     */
    private function expandCrop(array $crop, float $pageW, float $pageH): array
    {
        $growX = max(36, $crop['w'] * 0.22);
        $growY = max(36, $crop['h'] * 0.22);

        return $this->fittedCrop(
            $crop['x'] - $growX,
            $crop['y'] - $growY,
            $crop['w'] + ($growX * 2),
            $crop['h'] + ($growY * 2),
            max($pageW, 40),
            max($pageH, 40),
        );
    }

    private function dropSectionsWithoutVisibleWords(AddendumReading $reading, string $directory): void
    {
        if ($this->tesseractBinary() === null) {
            return;
        }

        $kept = [];

        foreach (array_values($reading->findings ?? []) as $index => $finding) {
            $path = $directory.'/crop-'.$index.'.jpg';

            if (! is_file($path)) {
                continue;
            }

            $kept[] = ['index' => $index, 'finding' => $finding];
        }

        $findings = [];

        foreach ($kept as $new => $item) {
            $current = $directory.'/crop-'.$item['index'].'.jpg';
            $renamed = $directory.'/crop-kept-'.$new.'.jpg';

            if ($item['index'] !== $new && is_file($current)) {
                rename($current, $renamed);
            }

            $findings[] = $item['finding'];
        }

        foreach ($findings as $index => $finding) {
            $renamed = $directory.'/crop-kept-'.$index.'.jpg';
            $final = $directory.'/crop-'.$index.'.jpg';

            if (is_file($renamed)) {
                if (is_file($final)) {
                    @unlink($final);
                }

                rename($renamed, $final);
            }

            unset($finding);
        }

        $counts = [];

        foreach (array_keys($reading->counts ?? []) as $keyword) {
            $counts[$keyword] = 0;
        }

        foreach ($findings as $finding) {
            foreach (explode(',', (string) ($finding['keyword'] ?? '')) as $keyword) {
                $keyword = trim($keyword);

                if ($keyword === '') {
                    continue;
                }

                $counts[$keyword] = ($counts[$keyword] ?? 0) + 1;
            }
        }

        $reading->findings = $findings;
        $reading->counts = $counts;
        $reading->missing = array_values(array_keys(array_filter(
            $counts,
            fn (int $count): bool => $count === 0,
        )));
        $reading->save();
    }

    /**
     * @return array{width: float, height: float}
     */
    private function pdfPageSize(string $path): array
    {
        foreach (['/opt/homebrew/bin/pdfinfo', '/usr/bin/pdfinfo', '/usr/local/bin/pdfinfo'] as $binary) {
            if (! is_executable($binary)) {
                continue;
            }

            $process = new Process([$binary, $path]);
            $process->setTimeout(8);

            try {
                $process->run();
            } catch (Throwable) {
                break;
            }

            if (preg_match('/Page size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts/i', $process->getOutput(), $match)) {
                return ['width' => (float) $match[1], 'height' => (float) $match[2]];
            }
        }

        return ['width' => 612.0, 'height' => 792.0];
    }

    private function tesseractBinary(): ?string
    {
        foreach (['/opt/homebrew/bin/tesseract', '/usr/local/bin/tesseract', '/usr/bin/tesseract'] as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function pdftocairoBinary(): ?string
    {
        return $this->commandBinary('pdftocairo', [
            '/opt/homebrew/bin/pdftocairo',
            '/usr/bin/pdftocairo',
            '/usr/local/bin/pdftocairo',
        ]);
    }

    private function location(string $page, string $text, int $offset, string $quote): string
    {
        $before = substr($text, max(0, $offset - 2500), min(2500, max(0, $offset)));

        if (preg_match_all('/\b((?:section|article|clause|item)\s+[A-Z0-9][A-Z0-9.\-]*)/i', $before, $headings) && $headings[1] !== []) {
            return $page.', '.end($headings[1]);
        }

        if (preg_match('/\b((?:section|article|clause|item)\s+[A-Z0-9][A-Z0-9.\-]*)/i', $quote, $match)) {
            return $page.', '.$match[1];
        }

        if (preg_match('/\b(\d{1,2}\.\d{1,2}(?:\.\d{1,2})?)\b/', $quote, $match)) {
            return $page.', clause '.$match[1];
        }

        return $page;
    }

    private function summary(string $keyword, string $matched, bool $exact, string $quote): string
    {
        $lead = $exact
            ? "Exact mention of {$keyword}."
            : "Related wording “{$matched}” stands in for {$keyword}.";

        if (preg_match('/\b(shall|must|required|override|supersede|delete|revise|modify|in lieu|add|except)\b/i', $quote)) {
            return $lead.' This language adds, limits, or changes an obligation in the base agreement.';
        }

        return $lead.' It identifies the term in this part of the addendum.';
    }

    private function plain(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function assertPublicUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $host === 'localhost') {
            throw ValidationException::withMessages([
                'source_url' => 'Enter a public http or https address.',
            ]);
        }

        $ip = gethostbyname($host);

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw ValidationException::withMessages([
                'source_url' => 'That address is not a public page.',
            ]);
        }
    }
}
