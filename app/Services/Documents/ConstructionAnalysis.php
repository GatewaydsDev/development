<?php

namespace App\Services\Documents;

use App\Jobs\AnalyzeConstructionDocument;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffDocument;
use App\Models\TakeoffDocumentPage;
use App\Models\TakeoffExtractedItem;
use App\Models\User;
use App\Support\TakeoffPdfScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ConstructionAnalysis
{
    /** @var list<array{page: int, width: float, height: float, items: list<array{text: string, x: float, y: float}>}>|null */
    private ?array $pages = null;

    private ?string $path = null;

    public function __construct(
        private readonly PdfTextLayout $layout,
        private readonly PdfPageImageRenderer $images,
        private readonly PageOcr $ocr,
        private readonly SheetIdentityReader $sheets,
        private readonly ScheduleRowExtractor $schedules,
        private readonly DocumentVisionClient $vision,
        private readonly ExtractionNormalizer $normalizer,
        private readonly DuplicateDoorCounter $duplicates,
        private readonly DoorScheduleInventory $inventory,
    ) {}

    public function start(Takeoff $takeoff, TakeoffDocument $document, User $user): TakeoffAnalysisRun
    {
        $current = TakeoffAnalysisRun::query()
            ->where('takeoff_document_id', $document->id)
            ->whereIn('status', ['queued', 'running'])
            ->latest('id')
            ->first();

        if ($current && $this->queued($current)) {
            return $current;
        }

        if ($current) {
            $current->forceFill([
                'status' => 'failed',
                'error' => 'The read stopped before it finished.',
            ])->save();
        }

        $run = TakeoffAnalysisRun::query()->create([
            'takeoff_id' => $takeoff->id,
            'takeoff_document_id' => $document->id,
            'status' => 'running',
            'created_by' => $user->id,
        ]);

        if (config('queue.default') === 'sync') {
            AnalyzeConstructionDocument::dispatch($run->id);
        }

        return $run;
    }

    public function step(TakeoffAnalysisRun $run): TakeoffAnalysisRun
    {
        if (config('queue.default') === 'sync' || ! in_array($run->status, ['queued', 'running'], true)) {
            return $run;
        }

        $lock = Cache::lock('takeoff-analysis-'.$run->id, 600);

        if (! $lock->get()) {
            return $run->fresh() ?? $run;
        }

        try {
            $run->refresh();

            if (! in_array($run->status, ['queued', 'running'], true) || $this->workerOwns($run)) {
                return $run;
            }

            $this->releaseIdleJob($run);
            @set_time_limit(0);
            $this->advance($run->id);
        } finally {
            $lock->release();
        }

        return $run->fresh() ?? $run;
    }

    public function advance(int $runId): bool
    {
        $run = TakeoffAnalysisRun::query()->with('document')->find($runId);

        if (! $run || ! $run->document || in_array($run->status, ['completed', 'failed'], true)) {
            return false;
        }

        $path = Storage::disk(config('takeoffs.disk'))->path($run->document->storage_path);

        if ($run->status === 'queued') {
            $run->forceFill(['status' => 'running'])->save();
        }

        try {
            $pages = $this->readPages($run, $path);
        } catch (\Throwable $exception) {
            $run->forceFill([
                'status' => 'failed',
                'error' => 'The PDF could not be read.',
            ])->save();
            report($exception);

            return false;
        }

        if ((int) $run->pages_total !== count($pages)) {
            $run->forceFill([
                'status' => 'running',
                'pages_total' => count($pages),
                'mode' => $run->mode ?: ($this->vision->available() ? 'vision' : 'text'),
            ])->save();
        }

        if ($pages === []) {
            $run->forceFill([
                'status' => 'failed',
                'error' => 'The PDF has no pages.',
            ])->save();

            return false;
        }

        $chunk = max(1, (int) config('takeoffs.analysis_pages_per_job', 1));
        $start = $run->pages_done;

        foreach (array_slice($pages, $start, $chunk) as $page) {
            $this->page($run, $path, $page);
            $run->pages_done++;
            $run->save();
        }

        if ($run->pages_done < $run->pages_total) {
            return true;
        }

        $tags = array_merge(
            $run->takeoff()->first()?->openings()->pluck('tag')->filter()->all() ?? [],
            TakeoffExtractedItem::query()
                ->where('takeoff_id', $run->takeoff_id)
                ->where('takeoff_document_id', '!=', $run->takeoff_document_id)
                ->where('counted', true)
                ->pluck('door_number')
                ->filter()
                ->all(),
        );
        $this->duplicates->apply($run->id, $tags);
        $run->forceFill(['status' => 'completed', 'error' => null])->save();

        return false;
    }

    /**
     * @param  array{page: int, width: float, height: float, items: list<array{text: string, x: float, y: float}>}  $page
     */
    private function page(TakeoffAnalysisRun $run, string $path, array $page): void
    {
        $items = $page['items'];
        $evidence = $this->evidence($items);
        $scanned = mb_strlen(trim($evidence)) < 20;
        $table = $this->schedules->rows($items);
        $needsVisual = $scanned || $table === [] || count($items) < 8;
        $imagePath = $needsVisual ? $this->image($run, $path, $page['page']) : null;
        $ocrText = null;

        if ($scanned && $imagePath !== null) {
            $ocrText = $this->ocr->read($imagePath);

            if ($ocrText !== null) {
                $items = array_merge($items, $this->ocr->lines($ocrText));
                $evidence = trim($evidence."\n".$ocrText);
                $scanned = mb_strlen(trim($evidence)) < 20;
                $table = $this->schedules->rows($items);
            }
        }

        $table = $this->mergeListedOpenings($table, $items, $evidence, $page['page']);
        $identity = $this->sheets->read($items);

        if ($scanned) {
            $identity['kinds'][] = 'scanned';
        }
        $seen = [];

        foreach ($table as $raw) {
            $seen[$this->doorKey($raw)] = true;
        }

        $visual = [];

        if ($this->vision->available() && ($table === [] || $scanned || count($items) < 8)) {
            try {
                $visual = $this->vision->extract($evidence, $imagePath, $identity);
            } catch (\Throwable $exception) {
                report($exception);
                $visual = [];
            }

            if ($visual !== [] && $run->mode === 'text') {
                $run->mode = 'mixed';
            }
        }

        $layout = 'takeoffs/'.$run->takeoff_id.'/analysis/'.$run->id.'/page-'.$page['page'].'.json';
        Storage::disk(config('takeoffs.disk'))->put($layout, json_encode([
            'width' => $page['width'],
            'height' => $page['height'],
            'items' => $items,
        ]) ?: '{}');

        $note = null;

        if ($scanned && $ocrText === null && ! $this->vision->available()) {
            $note = 'This page has no text layer. OCR is not installed and no vision model is configured, so it needs review.';
        }

        TakeoffDocumentPage::query()->updateOrCreate(
            ['analysis_run_id' => $run->id, 'page_number' => $page['page']],
            [
                'takeoff_document_id' => $run->takeoff_document_id,
                'drawing_number' => $identity['drawing_number'],
                'sheet_title' => $identity['sheet_title'],
                'revision_label' => $identity['revision_label'],
                'project_name' => $identity['project_name'],
                'text_layer' => ! $scanned,
                'scanned' => $scanned,
                'ocr_applied' => $ocrText !== null,
                'image_path' => $imagePath,
                'layout_path' => $layout,
                'kinds' => array_values(array_unique($identity['kinds'])),
                'review_note' => $note,
            ],
        );

        $imageOnly = $scanned && $ocrText === null;
        $scheduleRow = 0;

        foreach (array_merge($table, $visual) as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $raw = $this->labelWindow($raw);
            $key = $this->doorKey($raw);

            if ($key !== '' && isset($seen[$key]) && ! in_array($raw, $table, true)) {
                continue;
            }

            if ($key !== '') {
                $seen[$key] = true;
            }

            $item = $this->inventory->classify($this->normalizer->item($raw, $evidence !== '' ? $evidence : (string) ($raw['source_text'] ?? ''), $imageOnly));
            unset($item['countable']);

            if ($item['door_number'] === null && $item['asset_id'] === null) {
                continue;
            }

            $scheduleRow++;

            TakeoffExtractedItem::query()->create([
                'analysis_run_id' => $run->id,
                'takeoff_id' => $run->takeoff_id,
                'takeoff_document_id' => $run->takeoff_document_id,
                'page_number' => $page['page'],
                'schedule_row' => $scheduleRow,
                'drawing_number' => $identity['drawing_number'],
                ...$item,
                'counted' => false,
            ]);
        }
    }

    /**
     * @param  list<array{text: string, x: float, y: float}>  $items
     */
    private function evidence(array $items): string
    {
        return trim(implode("\n", array_map(fn (array $item): string => $item['text'], $items)));
    }

    private function image(TakeoffAnalysisRun $run, string $path, int $page): ?string
    {
        $relative = 'takeoffs/'.$run->takeoff_id.'/analysis/'.$run->id.'/page-'.$page.'.png';
        $destination = Storage::disk(config('takeoffs.disk'))->path($relative);
        $rendered = $this->images->render($path, $page, $destination);

        return $rendered ? $relative : null;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function doorKey(array $raw): string
    {
        $value = $raw['door_number']['value'] ?? $raw['door_number'] ?? $raw['asset_id']['value'] ?? $raw['asset_id'] ?? '';

        return strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', (string) $value));
    }

    /**
     * A positioned door schedule stays as it was read. A PDF that is only a list of openings
     * has no columns, so the same line reader used by the Openings tool supplies those rows.
     *
     * @param  list<array<string, mixed>>  $table
     * @param  list<array{text: string, x: float, y: float}>  $items
     * @return list<array<string, mixed>>
     */
    private function mergeListedOpenings(array $table, array $items, string $evidence, int $page): array
    {
        if (trim($evidence) === '' || ($this->isFloorPlan($evidence) && ! $this->isSchedule($evidence))) {
            return $table;
        }

        $scheduleFound = $table !== [];
        $seen = [];

        foreach ($table as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $key = $this->doorKey($raw);

            if ($key !== '') {
                $seen[$key] = true;
            }
        }

        foreach ($this->listedRows($this->readingLines($items), $page) as $raw) {
            $key = $this->doorKey($raw);

            if ($key === '' || isset($seen[$key]) || ! $this->keepListed($raw, $scheduleFound)) {
                continue;
            }

            $seen[$key] = true;
            $table[] = $raw;
        }

        return $table;
    }

    /**
     * @param  list<array{text: string, x: float, y: float}>  $items
     */
    private function readingLines(array $items): string
    {
        $buckets = [];

        foreach ($items as $item) {
            $text = trim($item['text']);

            if ($text === '') {
                continue;
            }

            $key = (int) round(((float) $item['y']) / 6);
            $buckets[$key]['y'] = (float) $item['y'];
            $buckets[$key]['cells'][] = ['text' => $text, 'x' => (float) $item['x']];
        }

        uasort($buckets, fn (array $a, array $b): int => $b['y'] <=> $a['y']);
        $lines = [];

        foreach ($buckets as $bucket) {
            $cells = $bucket['cells'];
            usort($cells, fn (array $a, array $b): int => $a['x'] <=> $b['x']);
            $lines[] = trim(implode(' ', array_map(fn (array $cell): string => $cell['text'], $cells)));
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listedRows(string $lines, int $page): array
    {
        if (trim($lines) === '') {
            return [];
        }

        $rows = [];

        foreach (TakeoffPdfScope::openingsFromSection('Openings', $lines, $page) as $opening) {
            if (! is_array($opening)) {
                continue;
            }

            $tag = strtoupper(trim((string) ($opening['tag'] ?? '')));

            if ($tag === '') {
                continue;
            }

            $rows[] = $this->listedRow($opening, $this->lineForTag($lines, $tag));
        }

        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $row = $this->openingLine((string) $line);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $opening
     * @return array<string, mixed>
     */
    private function listedRow(array $opening, string $line): array
    {
        $tag = strtoupper(trim((string) ($opening['tag'] ?? '')));
        [$width, $height] = $this->dimensions($line);
        $window = ($opening['opening_type'] ?? '') === 'window'
            || $this->windowTag($tag)
            || (preg_match('/\bwindows?\b/i', $line) === 1 && preg_match('/\bdoors?\b/i', $line) !== 1);
        $row = [
            'door_number' => ['value' => $tag, 'origin' => 'explicit', 'confidence' => 0.9],
            'source_text' => mb_substr($line !== '' ? $line : $tag, 0, 4000),
            'confidence' => 0.9,
        ];

        if ($window) {
            $row['door_type'] = ['value' => 'Window', 'origin' => preg_match('/\bwindows?\b/i', $line) === 1 ? 'explicit' : 'inferred', 'confidence' => 0.85];
        }

        if ($width !== null) {
            $row['width'] = ['value' => $width, 'origin' => 'explicit', 'confidence' => 0.9];
        } elseif (filled($opening['width'] ?? null)) {
            $row['width'] = ['value' => (string) $opening['width'], 'origin' => 'inferred', 'confidence' => 0.8];
        }

        if ($height !== null) {
            $row['height'] = ['value' => $height, 'origin' => 'explicit', 'confidence' => 0.9];
        } elseif (filled($opening['height'] ?? null)) {
            $row['height'] = ['value' => (string) $opening['height'], 'origin' => 'inferred', 'confidence' => 0.8];
        }

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function openingLine(string $line): ?array
    {
        $line = trim((string) preg_replace('/\s+/', ' ', $line));

        if ($line === '' || preg_match('/^(?:sheet|title|project|date|page|revision|rev)\b/i', $line) === 1) {
            return null;
        }

        if (preg_match('/^\d+\s*[\'′"]/u', $line) === 1 || preg_match('/^\d+(?:\.\d+)?\s*[x×]/iu', $line) === 1) {
            return null;
        }

        if (preg_match('/^([A-Z]{0,4}\d{1,5}(?:[.\-]\d{1,4})?[A-Z]?)\b/i', $line, $mark) !== 1) {
            return null;
        }

        $tag = strtoupper($mark[1]);

        if (preg_match('/^(?:SET|HW|HDW|HDWR|STC|QTY|19\d{2}|20\d{2})$/', $tag) === 1 || strlen((string) preg_replace('/[^A-Z0-9]/', '', $tag)) < 2) {
            return null;
        }

        [$width, $height] = $this->dimensions($line);
        $saysWindow = preg_match('/\bwindows?\b/i', $line) === 1;
        $saysDoor = preg_match('/\bdoors?\b/i', $line) === 1;
        $window = $this->windowTag($tag) || ($saysWindow && ! $saysDoor);

        if ($width === null && $height === null && ! $saysWindow && ! $saysDoor && ! $window) {
            return null;
        }

        $row = [
            'door_number' => ['value' => $tag, 'origin' => 'explicit', 'confidence' => 0.9],
            'source_text' => mb_substr($line, 0, 4000),
            'confidence' => ($width !== null || $height !== null) ? 0.9 : 0.7,
        ];

        if ($window) {
            $row['door_type'] = ['value' => 'Window', 'origin' => $saysWindow ? 'explicit' : 'inferred', 'confidence' => 0.85];
        }

        if ($width !== null) {
            $row['width'] = ['value' => $width, 'origin' => 'explicit', 'confidence' => 0.9];
        }

        if ($height !== null) {
            $row['height'] = ['value' => $height, 'origin' => 'explicit', 'confidence' => 0.9];
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function labelWindow(array $raw): array
    {
        $tag = strtoupper(trim((string) ($raw['door_number']['value'] ?? $raw['door_number'] ?? '')));
        $type = trim((string) ($raw['door_type']['value'] ?? (is_string($raw['door_type'] ?? null) ? $raw['door_type'] : '')));
        $source = (string) ($raw['source_text'] ?? '');
        $window = $this->windowTag($tag) || (preg_match('/\bwindows?\b/i', $source) === 1 && preg_match('/\bdoors?\b/i', $source) !== 1);

        if (! $window || preg_match('/^windows?$/i', $type) === 1 || $type !== '') {
            return $raw;
        }

        $raw['door_type'] = [
            'value' => 'Window',
            'origin' => preg_match('/\bwindows?\b/i', $source) === 1 ? 'explicit' : 'inferred',
            'confidence' => 0.85,
        ];

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function keepListed(array $raw, bool $scheduleFound): bool
    {
        $tag = strtoupper(trim((string) ($raw['door_number']['value'] ?? $raw['door_number'] ?? '')));
        $source = (string) ($raw['source_text'] ?? '');
        $hasSize = filled($raw['width']['value'] ?? null) || filled($raw['height']['value'] ?? null);

        if ($scheduleFound) {
            return $hasSize;
        }

        if ($hasSize || $this->windowTag($tag) || preg_match('/^(?:DR|WD|D)[-.]?\d/', $tag) === 1) {
            return true;
        }

        return preg_match('/\b(?:doors?|windows?)\b/i', $source) === 1;
    }

    private function lineForTag(string $lines, string $tag): string
    {
        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $line = trim((string) $line);

            if ($line !== '' && preg_match('/\b'.preg_quote($tag, '/').'\b/i', $line) === 1) {
                return $line;
            }
        }

        return $tag;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function dimensions(string $line): array
    {
        if (preg_match('/(\d+\s*[\'′]\s*-?\s*\d{0,2}(?:\s+\d+\s*\/\s*\d+)?\s*(?:["″]|in\.?)?)\s*[x×]\s*(\d+\s*[\'′]\s*-?\s*\d{0,2}(?:\s+\d+\s*\/\s*\d+)?\s*(?:["″]|in\.?)?)/iu', $line, $match) === 1) {
            return [trim($match[1]), trim($match[2])];
        }

        if (preg_match_all('/\d+\s*[\'′]\s*-?\s*\d{0,2}(?:\s+\d+\s*\/\s*\d+)?\s*["″]/u', $line, $found) >= 2) {
            return [trim($found[0][0]), trim($found[0][1])];
        }

        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:mm|cm|in|["″])?\s*[x×]\s*(\d+(?:\.\d+)?)\s*(?:mm|cm|in|["″])?/iu', $line, $match) === 1) {
            return [trim($match[1]), trim($match[2])];
        }

        return [null, null];
    }

    private function windowTag(string $tag): bool
    {
        return preg_match('/^(?:WIN|W)[-.]?\d/i', trim($tag)) === 1;
    }

    private function isFloorPlan(string $evidence): bool
    {
        return preg_match('/floor\s+plan/i', $evidence) === 1;
    }

    private function isSchedule(string $evidence): bool
    {
        return preg_match('/door\s*(?:and\s+|\/\s*)?(?:frame\s+)?schedule|schedule\s+of\s+doors|opening\s+schedule|doors?\s+schedule|window\s+schedule|schedule\s+of\s+windows|windows?\s+schedule/i', $evidence) === 1;
    }

    public function releaseStale(TakeoffAnalysisRun $run): TakeoffAnalysisRun
    {
        if (! in_array($run->status, ['queued', 'running'], true) || $this->queued($run)) {
            return $run;
        }

        if ($run->updated_at !== null && $run->updated_at->gt(now()->subSeconds(5))) {
            return $run;
        }

        $run->forceFill([
            'status' => 'failed',
            'error' => 'The read stopped before it finished.',
        ])->save();

        return $run;
    }

    private function queued(TakeoffAnalysisRun $run): bool
    {
        return $this->jobQuery($run)->exists();
    }

    private function workerOwns(TakeoffAnalysisRun $run): bool
    {
        $row = $this->jobQuery($run)->first();

        if ($row === null || $row->reserved_at === null) {
            return false;
        }

        $retryAfter = (int) config('queue.connections.'.config('queue.default').'.retry_after', 90);

        return (int) $row->reserved_at >= now()->subSeconds($retryAfter)->getTimestamp();
    }

    private function releaseIdleJob(TakeoffAnalysisRun $run): void
    {
        $retryAfter = (int) config('queue.connections.'.config('queue.default').'.retry_after', 90);
        $expired = now()->subSeconds($retryAfter)->getTimestamp();

        $this->jobQuery($run)
            ->where(function ($query) use ($expired): void {
                $query->whereNull('reserved_at')->orWhere('reserved_at', '<', $expired);
            })
            ->delete();
    }

    private function jobQuery(TakeoffAnalysisRun $run): \Illuminate\Database\Query\Builder
    {
        return DB::table('jobs')
            ->where('payload', 'like', '%AnalyzeConstructionDocument%')
            ->where('payload', 'like', '%i:'.$run->id.';%');
    }

    /**
     * @return list<array{page: int, width: float, height: float, items: list<array{text: string, x: float, y: float}>}>
     */
    private function readPages(TakeoffAnalysisRun $run, string $path): array
    {
        if ($this->path === $path && $this->pages !== null) {
            return $this->pages;
        }

        $relative = 'takeoffs/'.$run->takeoff_id.'/analysis/'.$run->id.'/pages.json';
        $disk = Storage::disk(config('takeoffs.disk'));

        if ($disk->exists($relative)) {
            $stored = json_decode($disk->get($relative), true);
            $this->path = $path;
            $this->pages = is_array($stored) ? $stored : [];

            return $this->pages;
        }

        $this->path = $path;
        $this->pages = $this->layout->pages($path);
        $disk->put($relative, json_encode($this->pages) ?: '[]');

        return $this->pages;
    }
}
