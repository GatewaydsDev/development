<?php

use App\Models\Project;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffCrossDiscrepancy;
use App\Models\TakeoffDocument;
use App\Models\TakeoffExtractedItem;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\Documents\DrawingCrossReference;

test('cross reference keeps both sides of every conflict', function () {
    $result = (new DrawingCrossReference)->evaluate([
        [
            'id' => 1,
            'filename' => 'A-601 Door Schedule.pdf',
            'document_type' => 'drawing',
            'pages' => [['page_number' => 1, 'drawing_number' => 'A-601', 'sheet_title' => 'Door schedule', 'kinds' => ['door_schedule']]],
            'items' => [
                door('101', ['opening_width' => "3'-0\"", 'width' => "3'-0\"", 'height' => "7'-0\"", 'door_material' => 'Hollow metal', 'hardware_set' => 'HW-1', 'specification_section' => '08 11 13', 'manufacturer' => 'Krieger', 'detail_references' => ['A-501'], 'source_text' => '101 HM HW-1']),
                door('103', ['opening_width' => "3'-0\"", 'width' => "3'-0\"", 'height' => "7'-0\"", 'door_material' => 'HM']),
                door('104', ['opening_width' => "3'-0\"", 'width' => "3'-0\"", 'height' => "7'-0\"", 'door_material' => 'HM', 'fire_rating' => '60 min', 'specification_section' => '08 11 13', 'manufacturer' => 'Krieger']),
                door('105', ['opening_width' => "3'-0\"", 'width' => "3'-0\"", 'height' => "7'-0\"", 'door_material' => 'HM', 'manufacturer' => 'Krieger', 'detail_references' => ['B-90']]),
            ],
        ],
        [
            'id' => 2,
            'filename' => 'A-101 Floor Plan.pdf',
            'document_type' => 'drawing',
            'pages' => [['page_number' => 2, 'drawing_number' => 'A-101', 'sheet_title' => 'First floor plan', 'kinds' => ['drawing_detail']]],
            'items' => [
                door('101', ['opening_width' => "3'-0\"", 'height' => "7'-0\"", 'page_number' => 2, 'drawing_number' => 'A-101']),
                door('102', ['opening_width' => "3'-0\"", 'height' => "7'-0\"", 'page_number' => 2, 'drawing_number' => 'A-101', 'source_text' => '102']),
                door('103', ['opening_width' => "4'-0\"", 'height' => "7'-0\"", 'page_number' => 2, 'drawing_number' => 'A-101']),
                door('104', ['opening_width' => "3'-0\"", 'height' => "7'-0\"", 'page_number' => 2, 'drawing_number' => 'A-101']),
                door('105', ['opening_width' => "3'-0\"", 'height' => "7'-0\"", 'page_number' => 2, 'drawing_number' => 'A-101']),
            ],
        ],
        [
            'id' => 3,
            'filename' => 'Hardware schedule.pdf',
            'document_type' => 'drawing',
            'pages' => [['page_number' => 1, 'drawing_number' => 'A-701', 'sheet_title' => 'Hardware schedule', 'kinds' => ['hardware_schedule']]],
            'items' => [
                door('101', ['hardware_set' => 'HW-1', 'drawing_number' => 'A-701']),
                door('103', ['hardware_set' => 'HW-4', 'drawing_number' => 'A-701']),
            ],
        ],
        [
            'id' => 4,
            'filename' => 'Door details.pdf',
            'document_type' => 'drawing',
            'pages' => [['page_number' => 1, 'drawing_number' => 'A-501', 'sheet_title' => 'Door frame details', 'kinds' => ['drawing_detail']]],
            'items' => [
                door('101', ['opening_width' => "3'-0\"", 'height' => "7'-0\"", 'door_material' => 'Stainless steel', 'drawing_number' => 'A-501', 'source_text' => '101 stainless']),
            ],
        ],
        [
            'id' => 5,
            'filename' => '08 14 00 hardware fire specification.pdf',
            'document_type' => 'drawing',
            'pages' => [['page_number' => 4, 'drawing_number' => '08 14 00', 'sheet_title' => 'Hardware and fire protection specification', 'kinds' => ['specification']]],
            'items' => [
                door('101', ['door_material' => 'Stainless steel', 'fire_rating' => '90 min', 'hardware_set' => 'HW-9', 'specification_section' => '08 14 00', 'manufacturer' => 'Other Co', 'page_number' => 4, 'drawing_number' => '08 14 00', 'source_text' => '101 stainless 90 min HW-9 Other Co']),
                door('104', ['door_material' => 'HM', 'fire_rating' => '45 min', 'hardware_set' => 'HW-1', 'specification_section' => '08 11 13', 'manufacturer' => 'Krieger', 'page_number' => 4]),
            ],
        ],
        [
            'id' => 6,
            'filename' => 'Addendum 1.pdf',
            'document_type' => 'drawing',
            'pages' => [['page_number' => 1, 'drawing_number' => 'ADD-1', 'sheet_title' => 'Addendum 1', 'kinds' => ['addendum']]],
            'items' => [
                door('101', ['door_material' => 'Stainless steel', 'opening_width' => "3'-0\"", 'height' => "7'-0\"", 'drawing_number' => 'ADD-1', 'source_text' => '101 revised to 101A stainless', 'comments' => '101 revised to 101A']),
            ],
        ],
    ]);

    $find = fn (string $door, string $kind, ?string $check = null) => collect($result['findings'])->first(fn (array $row): bool => $row['door_number'] === $door && $row['kind'] === $kind && ($check === null || $row['check'] === $check));

    expect(collect($result['checks'])->where('ran', true))->toHaveCount(10)
        ->and($find('102', 'missing_from_schedule', 'schedule_vs_plan'))->not->toBeNull()
        ->and($find('103', 'conflicting_dimensions', 'schedule_vs_plan')['source_a']['value'])->toBe("3'-0\"")
        ->and($find('103', 'conflicting_dimensions', 'schedule_vs_plan')['source_b']['value'])->toBe("4'-0\"")
        ->and($find('101', 'conflicting_materials', 'material_vs_specification')['source_a']['value'])->toBe('Hollow metal')
        ->and($find('101', 'conflicting_materials', 'material_vs_specification')['source_b']['value'])->toBe('Stainless steel')
        ->and($find('101', 'missing_fire_rating')['source_b']['value'])->toBe('90 min')
        ->and($find('104', 'conflicting_fire_rating'))->not->toBeNull()
        ->and($find('101', 'conflicting_hardware', 'hardware_vs_specification')['source_b']['value'])->toBe('HW-9')
        ->and($find('103', 'missing_hardware', 'schedule_vs_hardware')['source_b']['value'])->toBe('HW-4')
        ->and($find('101', 'revised_opening')['source_b']['value'])->toBe('101A')
        ->and($find('101', 'addendum_change')['source_a']['value'])->toBe('Hollow metal')
        ->and($find('105', 'missing_detail')['source_a']['value'])->toBe('B90')
        ->and($find('105', 'unclear_manufacturer'))->not->toBeNull()
        ->and($find('101', 'missing_specification'))->toBeNull();
});

test('a resolved discrepancy keeps the original sources and the schedule row', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Cross check lab',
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
    $schedule = crossDocument($takeoff, $user, 'A-601 Door Schedule.pdf');
    $plan = crossDocument($takeoff, $user, 'A-101 Floor Plan.pdf');
    $scheduleItem = crossItem($schedule, $user, 'Door schedule', ['door_schedule'], [
        'door_number' => '101',
        'opening_width' => "3'-0\"",
        'width' => "3'-0\"",
        'height' => "7'-0\"",
        'door_material' => 'Hollow metal',
        'source_text' => '101 hollow metal',
        'drawing_number' => 'A-601',
        'schedule_row' => 4,
    ]);
    crossItem($plan, $user, 'First floor plan', ['drawing_detail'], [
        'door_number' => '102',
        'opening_width' => "3'-0\"",
        'height' => "7'-0\"",
        'drawing_number' => 'A-101',
        'page_number' => 2,
        'source_text' => '102',
    ]);

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.cross-reference.store', $takeoff))
        ->assertOk()
        ->assertJsonPath('counts.open', 2);

    expect($scheduleItem->fresh()->door_material)->toBe('Hollow metal');

    $missing = TakeoffCrossDiscrepancy::query()->where('door_number', '102')->firstOrFail();

    $this->actingAs($user)
        ->patchJson(route('admin.takeoffs.cross-discrepancies.update', [$takeoff, $missing]), [
            'resolution_status' => 'resolved',
            'source_a' => ['value' => 'changed'],
        ])
        ->assertStatus(422);

    $this->actingAs($user)
        ->patchJson(route('admin.takeoffs.cross-discrepancies.update', [$takeoff, $missing]), [
            'resolution_status' => 'resolved',
            'resolution_note' => 'Confirmed with the architect. The plan mark stays off the schedule.',
            'source_a' => ['value' => 'changed'],
        ])
        ->assertOk()
        ->assertJsonPath('counts.resolved', 1);

    $missing->refresh();

    expect($missing->resolution_status)->toBe('resolved')
        ->and($missing->verification_status)->toBe('verified')
        ->and($missing->source_a['value'])->toBe('102')
        ->and($missing->source_a['source_text'])->toBe('102')
        ->and($missing->source_b['value'])->toBeNull()
        ->and($scheduleItem->fresh()->door_material)->toBe('Hollow metal');
});

function door(string $number, array $values = []): array
{
    return [
        'id' => crc32($number.json_encode($values)),
        'door_number' => $number,
        'page_number' => 1,
        'drawing_number' => 'A-601',
        'schedule_row' => 1,
        'source_text' => $number,
        ...$values,
    ];
}

function crossDocument(Takeoff $takeoff, User $user, string $name): TakeoffDocument
{
    return $takeoff->documents()->create([
        'original_filename' => $name,
        'storage_path' => 'takeoffs/'.md5($name).'.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
}

function crossItem(TakeoffDocument $document, User $user, string $title, array $kinds, array $values): TakeoffExtractedItem
{
    $run = TakeoffAnalysisRun::query()->firstOrCreate(
        ['takeoff_document_id' => $document->id, 'status' => 'completed'],
        [
            'takeoff_id' => $document->takeoff_id,
            'pages_total' => 1,
            'pages_done' => 1,
            'created_by' => $user->id,
        ],
    );
    $page = $values['page_number'] ?? 1;
    $run->pages()->firstOrCreate(
        ['page_number' => $page],
        [
            'takeoff_document_id' => $document->id,
            'drawing_number' => $values['drawing_number'] ?? null,
            'sheet_title' => $title,
            'kinds' => $kinds,
        ],
    );

    return $run->items()->create([
        'takeoff_id' => $document->takeoff_id,
        'takeoff_document_id' => $document->id,
        'page_number' => $page,
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
        ...$values,
    ]);
}
