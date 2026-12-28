<?php

namespace App\Services\Documents;

use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffCrossDiscrepancy;
use App\Models\TakeoffExtractedItem;
use App\Models\TakeoffRfqPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ManufacturerRfq
{
    public const PACKAGES = [
        'stainless_steel' => 'Stainless steel doors',
        'hollow_metal' => 'Hollow metal doors',
        'blast' => 'Blast doors',
        'watertight' => 'Watertight doors',
        'flood' => 'Flood doors',
        'acoustic' => 'Acoustic doors',
        'overhead_coiling' => 'Overhead coiling doors',
        'rolling_steel' => 'Rolling steel doors',
        'security' => 'Security door assemblies',
        'other' => 'Other verified doors',
    ];

    public function __construct(
        private readonly DoorScheduleInventory $inventory,
        private readonly DrawingCrossReference $crossReference,
    ) {}

    public function store(Takeoff $takeoff, User $user): int
    {
        $built = $this->build($takeoff);

        DB::transaction(function () use ($takeoff, $user, $built): void {
            TakeoffRfqPackage::query()->where('takeoff_id', $takeoff->id)->delete();

            foreach ($built as $package) {
                $saved = $takeoff->rfqPackages()->create([
                    'package_key' => $package['package_key'],
                    'title' => $package['title'],
                    'questions' => $package['questions'],
                    'created_by' => $user->id,
                ]);

                foreach ($package['lines'] as $index => $line) {
                    $saved->lines()->create([
                        'takeoff_id' => $takeoff->id,
                        'sort_order' => $index + 1,
                        ...$line,
                    ]);
                }
            }
        });

        $takeoff->record($user, 'rfq.built', 'Built '.count($built).' manufacturer RFQ packages from verified openings.');

        return count($built);
    }

    /**
     * @return list<array{package_key: string, title: string, questions: list<string>, lines: list<array<string, mixed>>}>
     */
    public function build(Takeoff $takeoff): array
    {
        $rows = $this->verifiedRows($takeoff);
        $questions = $this->openQuestions($takeoff);
        $buckets = [];

        foreach ($rows as $row) {
            $keys = $this->packageKeys($row);

            if ($keys === []) {
                $keys = ['other'];
            }

            foreach ($keys as $key) {
                $group = $this->groupKey($row);
                $buckets[$key][$group][] = $row;
            }
        }

        $packages = [];

        foreach (self::PACKAGES as $key => $title) {
            if (! isset($buckets[$key])) {
                continue;
            }

            $lines = [];
            $packageQuestions = [];

            foreach ($buckets[$key] as $groupRows) {
                $line = $this->line($groupRows, $questions);
                $lines[] = $line;
                $packageQuestions = array_values(array_unique([...$packageQuestions, ...$line['questions']]));
            }

            $packages[] = [
                'package_key' => $key,
                'title' => $title,
                'questions' => $packageQuestions,
                'lines' => $lines,
            ];
        }

        return $packages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function verifiedRows(Takeoff $takeoff): array
    {
        $rows = [];

        foreach ($takeoff->documents()->orderBy('id')->get() as $document) {
            $run = TakeoffAnalysisRun::query()
                ->where('takeoff_document_id', $document->id)
                ->where('status', 'completed')
                ->latest('id')
                ->first();

            if ($run === null) {
                continue;
            }

            $run->load(['pages', 'items']);
            $sameRun = $run->items->pluck('id')->all();

            foreach ($run->items as $item) {
                if ($item->verification_status !== 'verified') {
                    continue;
                }

                if (! filled($item->door_number) && ! filled($item->asset_id)) {
                    continue;
                }

                if ($item->duplicate_of_id !== null && in_array((int) $item->duplicate_of_id, $sameRun, true)) {
                    continue;
                }

                $page = $run->pages->firstWhere('page_number', $item->page_number);
                $roles = $this->crossReference->pageRoles([
                    'filename' => $document->original_filename,
                    'document_type' => $document->document_type,
                ], [
                    'sheet_title' => $page?->sheet_title,
                    'drawing_number' => $page?->drawing_number ?: $item->drawing_number,
                    'kinds' => $page?->kinds ?? [],
                ]);

                if (! in_array('door_schedule', $roles, true)) {
                    continue;
                }

                $locked = ($item->field_origins['assembly'] ?? null) === 'verified' ? $item->assembly : null;
                $classified = $this->inventory->classify($item->toArray(), $locked);
                $rows[] = [
                    'door_number' => $classified['door_number'] ?? $item->door_number,
                    'asset_id' => $classified['asset_id'] ?? $item->asset_id,
                    'door_type' => $classified['door_type'] ?? null,
                    'door_material' => $classified['door_material'] ?? null,
                    'frame_type' => $classified['frame_type'] ?? null,
                    'frame_material' => $classified['frame_material'] ?? null,
                    'frame_profile' => $classified['frame_profile'] ?? null,
                    'opening_width' => $classified['opening_width'] ?? null,
                    'height' => $classified['height'] ?? null,
                    'thickness' => $classified['thickness'] ?? null,
                    'fire_rating' => $classified['fire_rating'] ?? null,
                    'hardware_set' => $classified['hardware_set'] ?? null,
                    'specification_section' => $classified['specification_section'] ?? null,
                    'manufacturer' => $classified['manufacturer'] ?? null,
                    'specialty' => $classified['specialty'] ?? [],
                    'assembly' => $classified['assembly'] ?? null,
                    'leaf_count' => $classified['leaf_count'] ?? null,
                    'missing_fields' => $classified['missing_fields'] ?? [],
                    'comments' => $classified['comments'] ?? null,
                    'drawing_number' => $item->drawing_number,
                    'page' => $item->page_number,
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<string, list<string>>
     */
    private function openQuestions(Takeoff $takeoff): array
    {
        $byDoor = [];
        $rows = TakeoffCrossDiscrepancy::query()
            ->where('takeoff_id', $takeoff->id)
            ->where('resolution_status', 'open')
            ->get();

        foreach ($rows as $row) {
            $key = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', (string) $row->door_number));

            if ($key === '') {
                continue;
            }

            $byDoor[$key][] = $row->description;
        }

        return $byDoor;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function packageKeys(array $row): array
    {
        $text = strtolower(implode(' ', array_filter([
            $row['door_material'] ?? null,
            $row['door_type'] ?? null,
            $row['comments'] ?? null,
            $row['assembly'] ?? null,
            implode(' ', $row['specialty'] ?? []),
        ])));
        $keys = [];

        if (preg_match('/stainless|\bss\b|\bsst\b/', $text) === 1) {
            $keys[] = 'stainless_steel';
        }

        if (preg_match('/hollow\s+metal|\bhm\b/', $text) === 1) {
            $keys[] = 'hollow_metal';
        }

        if (preg_match('/\bblast\b/', $text) === 1) {
            $keys[] = 'blast';
        }

        if (preg_match('/watertight/', $text) === 1) {
            $keys[] = 'watertight';
        }

        if (preg_match('/\bflood\b/', $text) === 1) {
            $keys[] = 'flood';
        }

        if (preg_match('/acoustic/', $text) === 1) {
            $keys[] = 'acoustic';
        }

        if (($row['assembly'] ?? null) === 'coiling' || preg_match('/coiling|overhead/', $text) === 1) {
            $keys[] = 'overhead_coiling';
        }

        if (preg_match('/rolling\s+(?:steel|shutter)/', $text) === 1) {
            $keys[] = 'rolling_steel';
        }

        if (preg_match('/security/', $text) === 1) {
            $keys[] = 'security';
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function groupKey(array $row): string
    {
        return implode('|', [
            $this->token($row['manufacturer'] ?? null),
            $this->token($row['door_material'] ?? null),
            $this->token($row['door_type'] ?? null),
            $this->token(implode(' ', array_filter([$row['frame_type'] ?? null, $row['frame_material'] ?? null, $row['frame_profile'] ?? null]))),
            $this->token(implode(' ', $row['specialty'] ?? [])),
            $this->token($row['hardware_set'] ?? null),
            $this->token($row['specification_section'] ?? null),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, list<string>>  $openQuestions
     * @return array<string, mixed>
     */
    private function line(array $rows, array $openQuestions): array
    {
        $first = $rows[0];
        $doors = [];
        $assets = [];
        $sizes = [];
        $drawings = [];
        $specs = [];
        $questions = [];
        $leaves = 0;
        $leavesKnown = false;

        foreach ($rows as $row) {
            if (filled($row['door_number'] ?? null)) {
                $doors[] = (string) $row['door_number'];
            }

            if (filled($row['asset_id'] ?? null)) {
                $assets[] = (string) $row['asset_id'];
            }

            $size = trim(implode(' x ', array_filter([$row['opening_width'] ?? null, $row['height'] ?? null])));

            if ($size !== '') {
                $sizes[] = $size;
            }

            if (filled($row['drawing_number'] ?? null) || filled($row['page'] ?? null)) {
                $drawings[] = trim(($row['drawing_number'] ?? '').' p. '.($row['page'] ?? ''));
            }

            if (filled($row['specification_section'] ?? null)) {
                $specs[] = (string) $row['specification_section'];
            }

            foreach ($row['missing_fields'] ?? [] as $missing) {
                $questions[] = ($row['door_number'] ?: 'An opening').' is missing '.$missing.'.';
            }

            $key = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', (string) ($row['door_number'] ?? '')));

            foreach ($openQuestions[$key] ?? [] as $question) {
                $questions[] = $question;
            }

            if ($row['leaf_count'] !== null) {
                $leaves += (int) $row['leaf_count'];
                $leavesKnown = true;
            }
        }

        $frame = implode(' / ', array_filter([
            $first['frame_type'] ?? null,
            $first['frame_material'] ?? null,
            $first['frame_profile'] ?? null,
        ]));

        return [
            'door_numbers' => array_values(array_unique($doors)),
            'asset_ids' => array_values(array_unique($assets)),
            'quantity' => count($rows),
            'leaf_quantity' => $leavesKnown ? $leaves : null,
            'dimensions' => implode('; ', array_unique($sizes)) ?: null,
            'material' => $first['door_material'] ?? null,
            'thickness' => $first['thickness'] ?? null,
            'fire_rating' => $first['fire_rating'] ?? null,
            'hardware' => $first['hardware_set'] ?? null,
            'frame' => $frame !== '' ? $frame : null,
            'door_type' => $first['door_type'] ?? null,
            'specialty' => implode(', ', $first['specialty'] ?? []) ?: null,
            'drawing_references' => implode('; ', array_unique($drawings)) ?: null,
            'specification_references' => implode('; ', array_unique($specs)) ?: null,
            'questions' => array_values(array_unique($questions)),
        ];
    }

    private function token(mixed $value): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $value)));
    }
}
