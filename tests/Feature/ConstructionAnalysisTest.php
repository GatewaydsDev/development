<?php

use App\Models\Project;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffDocument;
use App\Models\TakeoffExtractedItem;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\Documents\DoorScheduleInventory;
use App\Services\Documents\ExtractionNormalizer;
use App\Services\Documents\PdfPageImageRenderer;
use App\Services\Documents\PdfTextLayout;
use App\Services\Documents\ScheduleRowExtractor;
use Illuminate\Support\Facades\Storage;

test('an explicit value that is not on the page is dropped', function () {
    $item = (new ExtractionNormalizer)->item([
        'door_number' => ['value' => '999', 'origin' => 'explicit', 'confidence' => 0.99],
        'width' => ['value' => "3'-0\"", 'origin' => 'illegible'],
        'source_text' => '999',
    ], "101 HM 3'-0\" x 7'-0\"", false);

    expect($item['door_number'])->toBeNull()
        ->and($item['width'])->toBeNull()
        ->and($item['verification_status'])->toBe('needs_review')
        ->and($item['countable'])->toBeFalse()
        ->and($item['field_origins']['door_number'])->toBe('missing')
        ->and($item['field_origins']['width'])->toBe('missing');
});

test('a schedule row keeps the printed size and flags an abbreviation', function () {
    $rows = (new ScheduleRowExtractor)->rows([
        ['text' => 'DOOR SCHEDULE', 'x' => 40, 'y' => 700],
        ['text' => 'MARK', 'x' => 40, 'y' => 680],
        ['text' => 'WIDTH', 'x' => 140, 'y' => 680],
        ['text' => 'HEIGHT', 'x' => 240, 'y' => 680],
        ['text' => 'TYPE', 'x' => 340, 'y' => 680],
        ['text' => '101', 'x' => 40, 'y' => 660],
        ['text' => "3'-0\"", 'x' => 140, 'y' => 660],
        ['text' => "7'-0\"", 'x' => 240, 'y' => 660],
        ['text' => 'HM', 'x' => 340, 'y' => 660],
    ]);

    $item = (new ExtractionNormalizer)->item($rows[0], "DOOR SCHEDULE\nMARK WIDTH HEIGHT TYPE\n101 3'-0\" 7'-0\" HM", false);

    expect($item['door_number'])->toBe('101')
        ->and($item['width'])->toBe("3'-0\"")
        ->and($item['height'])->toBe("7'-0\"")
        ->and($item['door_type'])->toBe('HM')
        ->and($item['specialty'])->toContain('hollow metal')
        ->and($item['field_origins']['door_number'])->toBe('explicit')
        ->and($item['field_origins']['specialty'])->toBe('inferred')
        ->and($item['countable'])->toBeTrue();
});

test('a schedule whose text shares one coordinate still becomes openings', function () {
    $cells = [
        'FRAME', 'DOOR', 'HEIGHT', 'HARDWARE', 'COMMENTS',
        '47.99.CO01.01', 'NP1-1 F-1 CE', '--', 'A CE', '3\' - 0" 0\' - 0" 7\' - 2"', '1 3/4" 2/A-910', '2/A-910', '2 HR', '7', 'A', '08 13 14.54.0 - BLAST DOORS',
        '47.999.AH02.01', '105-1 F-1 SST', 'FP-1', 'F SST', '3\' - 0" 3\' - 0" 7\' - 2"', '1 3/4" 1/A-910', '1/A-910', '3/4 HR', '6', 'B', '08 71 01.0 - SECURITY DOOR HARDWARE',
    ];
    $rows = (new ScheduleRowExtractor)->rows(array_map(
        fn (string $text): array => ['text' => $text, 'x' => 124.2, 'y' => 146],
        $cells,
    ));

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['door_number']['value'])->toBe('NP1-1')
        ->and($rows[0]['asset_id']['value'])->toBe('47.99.CO01.01')
        ->and($rows[0]['width']['value'])->toBe('3\' - 0"')
        ->and($rows[0]['height']['value'])->toBe('7\' - 2"')
        ->and($rows[0]['inactive_leaf_width']['value'])->toBeNull()
        ->and($rows[0]['fire_rating']['value'])->toBe('2 HR')
        ->and($rows[0]['door_material']['value'])->toBe('CE')
        ->and($rows[0]['comments']['value'])->toContain('BLAST DOORS')
        ->and($rows[1]['door_number']['value'])->toBe('105-1')
        ->and($rows[1]['inactive_leaf_width']['value'])->toBe('3\' - 0"')
        ->and($rows[1]['door_material']['value'])->toBe('SST')
        ->and($rows[1]['frame_profile']['value'])->toBe('FP-1');
});

test('a drawing analysis counts one explicit door and does not count the copy', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    Storage::disk(config('takeoffs.disk'))->put('takeoffs/analysis-test.pdf', "%PDF-1.4\n");
    Storage::disk(config('takeoffs.disk'))->deleteDirectory('takeoffs/'.$takeoff->id.'/analysis');
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-601.pdf',
        'storage_path' => 'takeoffs/analysis-test.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'schedule',
        'uploaded_by' => $user->id,
    ]);

    app()->instance(PdfTextLayout::class, new class extends PdfTextLayout
    {
        public function pages(string $path): array
        {
            return [
                [
                    'page' => 1,
                    'width' => 612,
                    'height' => 792,
                    'items' => [
                        ['text' => 'DOOR SCHEDULE', 'x' => 40, 'y' => 720],
                        ['text' => 'Sheet: A-601', 'x' => 40, 'y' => 740],
                        ['text' => 'MARK', 'x' => 40, 'y' => 680],
                        ['text' => 'WIDTH', 'x' => 140, 'y' => 680],
                        ['text' => 'HEIGHT', 'x' => 240, 'y' => 680],
                        ['text' => '101', 'x' => 40, 'y' => 660],
                        ['text' => "3'-0\"", 'x' => 140, 'y' => 660],
                        ['text' => "7'-0\"", 'x' => 240, 'y' => 660],
                    ],
                ],
                [
                    'page' => 2,
                    'width' => 612,
                    'height' => 792,
                    'items' => [
                        ['text' => '101 3\'-0" x 7\'-0"', 'x' => 40, 'y' => 400],
                    ],
                ],
            ];
        }
    });
    app()->instance(PdfPageImageRenderer::class, new class extends PdfPageImageRenderer
    {
        public function render(string $pdfPath, int $page, string $destination): ?string
        {
            return null;
        }
    });

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.documents.analysis.store', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('run.status', 'completed')
        ->assertJsonPath('run.pages_total', 2)
        ->assertJsonPath('run.pages_done', 2)
        ->assertJsonPath('run.percent', 100);

    $counted = TakeoffExtractedItem::query()->where('counted', true)->get();
    $copies = TakeoffExtractedItem::query()->whereNotNull('duplicate_of_id')->get();

    expect($counted)->toHaveCount(1)
        ->and($counted->first()->door_number)->toBe('101')
        ->and($counted->first()->width)->toBe("3'-0\"")
        ->and($counted->first()->assembly)->toBe('single')
        ->and($counted->first()->leaf_count)->toBe(1)
        ->and($copies)->toHaveCount(1)
        ->and($copies->first()->counted)->toBeFalse();
});

test('analysis progress is the share of pages already read', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-601.pdf',
        'storage_path' => 'takeoffs/analysis-progress.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'schedule',
        'uploaded_by' => $user->id,
    ]);
    TakeoffAnalysisRun::query()->create([
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'status' => 'running',
        'pages_total' => 3,
        'pages_done' => 1,
        'created_by' => $user->id,
    ]);

    $this->actingAs($user)
        ->getJson(route('admin.takeoffs.documents.analysis.show', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('run.pages_done', 1)
        ->assertJsonPath('run.pages_total', 3)
        ->assertJsonPath('run.percent', 33);
});

test('checking the analysis reads the next page when no queue worker is running', function () {
    config(['queue.default' => 'database']);
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    Storage::disk(config('takeoffs.disk'))->put('takeoffs/analysis-step.pdf', "%PDF-1.4\n");
    Storage::disk(config('takeoffs.disk'))->deleteDirectory('takeoffs/'.$takeoff->id.'/analysis');
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-601.pdf',
        'storage_path' => 'takeoffs/analysis-step.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'schedule',
        'uploaded_by' => $user->id,
    ]);
    app()->instance(PdfTextLayout::class, new class extends PdfTextLayout
    {
        public function pages(string $path): array
        {
            return [
                ['page' => 1, 'width' => 612, 'height' => 792, 'items' => [
                    ['text' => 'DOOR SCHEDULE', 'x' => 40, 'y' => 720],
                    ['text' => '101', 'x' => 40, 'y' => 660],
                    ['text' => "3'-0\"", 'x' => 140, 'y' => 660],
                    ['text' => "7'-0\"", 'x' => 240, 'y' => 660],
                ]],
                ['page' => 2, 'width' => 612, 'height' => 792, 'items' => [
                    ['text' => 'DOOR SCHEDULE', 'x' => 40, 'y' => 720],
                    ['text' => '102', 'x' => 40, 'y' => 660],
                    ['text' => "3'-0\"", 'x' => 140, 'y' => 660],
                    ['text' => "7'-0\"", 'x' => 240, 'y' => 660],
                ]],
            ];
        }
    });
    app()->instance(PdfPageImageRenderer::class, new class extends PdfPageImageRenderer
    {
        public function render(string $pdfPath, int $page, string $destination): ?string
        {
            return null;
        }
    });

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.documents.analysis.store', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('run.status', 'running')
        ->assertJsonPath('run.pages_done', 0)
        ->assertJsonPath('run.percent', 0);

    $this->actingAs($user)
        ->getJson(route('admin.takeoffs.documents.analysis.show', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('run.pages_done', 1)
        ->assertJsonPath('run.pages_total', 2)
        ->assertJsonPath('run.percent', 50);

    $this->actingAs($user)
        ->getJson(route('admin.takeoffs.documents.analysis.show', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('run.status', 'completed')
        ->assertJsonPath('run.pages_done', 2)
        ->assertJsonPath('run.percent', 100);
});

test('a pair is one opening and two leaves, and a coiling door is not a hinged leaf', function () {
    $inventory = new DoorScheduleInventory;
    $rows = [
        $inventory->classify([
            'id' => 1,
            'counted' => true,
            'page_number' => 3,
            'schedule_row' => 1,
            'drawing_number' => 'A-601',
            'door_number' => '101',
            'door_type' => 'HM',
            'material' => 'HM',
            'width' => "6'-0\"",
            'height' => "7'-0\"",
            'active_leaf_width' => "3'-0\"",
            'inactive_leaf_width' => "3'-0\"",
            'source_text' => '101 pair',
            'specialty' => ['hollow metal'],
            'field_origins' => ['door_number' => 'explicit', 'width' => 'explicit'],
            'missing_fields' => [],
        ]),
        $inventory->classify([
            'id' => 2,
            'counted' => true,
            'page_number' => 3,
            'schedule_row' => 2,
            'door_number' => 'C1',
            'door_type' => 'Overhead coiling',
            'width' => "10'-0\"",
            'height' => "12'-0\"",
            'source_text' => 'C1 overhead coiling',
            'specialty' => ['overhead coiling'],
            'field_origins' => ['door_number' => 'explicit'],
            'missing_fields' => [],
        ]),
        $inventory->classify([
            'id' => 3,
            'counted' => true,
            'page_number' => 4,
            'schedule_row' => 1,
            'door_number' => '201',
            'door_type' => 'Pair',
            'width' => "5'-0\"",
            'height' => "7'-0\"",
            'active_leaf_width' => "3'-0\"",
            'inactive_leaf_width' => "3'-0\"",
            'source_text' => '201 pair',
            'specialty' => [],
            'field_origins' => [],
            'missing_fields' => [],
        ]),
    ];

    expect($rows[0]['assembly'])->toBe('double')
        ->and($rows[0]['leaf_count'])->toBe(2)
        ->and($rows[0]['width_discrepancy'])->toBeFalse()
        ->and($rows[1]['assembly'])->toBe('coiling')
        ->and($rows[1]['leaf_count'])->toBeNull()
        ->and($rows[2]['width_discrepancy'])->toBeTrue();

    $summary = $inventory->summarize($rows);

    expect($summary['openings'])->toBe(3)
        ->and($summary['leaves'])->toBe(4)
        ->and($summary['single'])->toBe(0)
        ->and($summary['double'])->toBe(2)
        ->and($summary['coiling'])->toBe(1)
        ->and($summary['hollow_metal'])->toBe(1)
        ->and($summary['discrepancy'])->toBeTrue()
        ->and($summary['trace'])->toHaveCount(3)
        ->and($summary['trace'][0]['page'])->toBe(3)
        ->and($summary['trace'][0]['openings'])->toBe(1)
        ->and($summary['trace'][0]['leaves'])->toBe(2);
});

test('a corrected schedule row can be saved as the verified takeoff', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    Storage::disk(config('takeoffs.disk'))->put('takeoffs/inventory-test.pdf', "%PDF-1.4\n");
    Storage::disk(config('takeoffs.disk'))->deleteDirectory('takeoffs/'.$takeoff->id.'/analysis');
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-601.pdf',
        'storage_path' => 'takeoffs/inventory-test.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'schedule',
        'uploaded_by' => $user->id,
    ]);
    app()->instance(PdfTextLayout::class, new class extends PdfTextLayout
    {
        public function pages(string $path): array
        {
            return [[
                'page' => 1,
                'width' => 612,
                'height' => 792,
                'items' => [
                    ['text' => 'DOOR SCHEDULE', 'x' => 40, 'y' => 720],
                    ['text' => 'MARK', 'x' => 40, 'y' => 680],
                    ['text' => 'WIDTH', 'x' => 140, 'y' => 680],
                    ['text' => 'HEIGHT', 'x' => 240, 'y' => 680],
                    ['text' => '101', 'x' => 40, 'y' => 660],
                    ['text' => "3'-0\"", 'x' => 140, 'y' => 660],
                    ['text' => "7'-0\"", 'x' => 240, 'y' => 660],
                ],
            ]];
        }
    });
    app()->instance(PdfPageImageRenderer::class, new class extends PdfPageImageRenderer
    {
        public function render(string $pdfPath, int $page, string $destination): ?string
        {
            return null;
        }
    });

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.documents.analysis.store', [$takeoff, $document]))
        ->assertOk();

    $item = TakeoffExtractedItem::query()->where('counted', true)->firstOrFail();

    $this->actingAs($user)
        ->putJson(route('admin.takeoffs.extracted-items.update', [$takeoff, $item]), [
            'door_number' => '101',
            'assembly' => 'double',
            'opening_width' => "6'-0\"",
            'active_leaf_width' => "3'-0\"",
            'inactive_leaf_width' => "3'-0\"",
            'height' => "7'-0\"",
            'door_type' => 'Hollow metal',
            'door_material' => 'Hollow metal',
            'manufacturer' => 'Krieger',
        ])
        ->assertOk()
        ->assertJsonPath('summary.openings', 1)
        ->assertJsonPath('summary.leaves', 2)
        ->assertJsonPath('summary.double', 1)
        ->assertJsonPath('summary.hollow_metal', 1);

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.documents.inventory.save', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('summary.leaves', 2);

    expect($item->fresh()->assembly)->toBe('double')
        ->and($item->fresh()->leaf_count)->toBe(2)
        ->and($item->fresh()->run->verified_at)->not->toBeNull()
        ->and($item->fresh()->run->summary['openings'])->toBe(1);
});

test('an openings list pdf is read for doors and windows', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Opening takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    Storage::disk(config('takeoffs.disk'))->put('takeoffs/openings-list.pdf', "%PDF-1.4\n");
    Storage::disk(config('takeoffs.disk'))->deleteDirectory('takeoffs/'.$takeoff->id.'/analysis');
    $document = $takeoff->documents()->create([
        'original_filename' => 'openings.pdf',
        'storage_path' => 'takeoffs/openings-list.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'schedule',
        'uploaded_by' => $user->id,
    ]);
    app()->instance(PdfTextLayout::class, new class extends PdfTextLayout
    {
        public function pages(string $path): array
        {
            return [[
                'page' => 1,
                'width' => 612,
                'height' => 792,
                'items' => [
                    ['text' => 'Opening Number', 'x' => 40, 'y' => 700],
                    ['text' => 'Width', 'x' => 220, 'y' => 700],
                    ['text' => 'Height', 'x' => 400, 'y' => 700],
                    ['text' => '100-1', 'x' => 40, 'y' => 670],
                    ['text' => "3'-0\"", 'x' => 220, 'y' => 670],
                    ['text' => "7'-0\"", 'x' => 400, 'y' => 670],
                    ['text' => 'W2', 'x' => 40, 'y' => 640],
                    ['text' => "4'-0\"", 'x' => 220, 'y' => 640],
                    ['text' => "4'-0\"", 'x' => 400, 'y' => 640],
                    ['text' => 'Window', 'x' => 520, 'y' => 640],
                    ['text' => 'D4 Door 3\'-0" x 7\'-0" Stair', 'x' => 36, 'y' => 600],
                ],
            ]];
        }
    });
    app()->instance(PdfPageImageRenderer::class, new class extends PdfPageImageRenderer
    {
        public function render(string $pdfPath, int $page, string $destination): ?string
        {
            return null;
        }
    });

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.documents.analysis.store', [$takeoff, $document]))
        ->assertOk()
        ->assertJsonPath('run.status', 'completed');

    $counted = TakeoffExtractedItem::query()->where('takeoff_id', $takeoff->id)->where('counted', true)->orderBy('door_number')->get();

    expect($counted->pluck('door_number')->all())->toEqualCanonicalizing(['100-1', 'D4', 'W2'])
        ->and($counted->firstWhere('door_number', '100-1')?->width)->toBe("3'-0\"")
        ->and($counted->firstWhere('door_number', '100-1')?->height)->toBe("7'-0\"")
        ->and($counted->firstWhere('door_number', '100-1')?->assembly)->toBe('single')
        ->and($counted->firstWhere('door_number', 'W2')?->door_type)->toBe('Window')
        ->and($counted->firstWhere('door_number', 'W2')?->assembly)->toBe('window')
        ->and($counted->firstWhere('door_number', 'W2')?->width)->toBe("4'-0\"")
        ->and($counted->firstWhere('door_number', 'D4')?->assembly)->toBe('single')
        ->and($counted->firstWhere('door_number', 'D4')?->width)->toBe("3'-0\"");
});
