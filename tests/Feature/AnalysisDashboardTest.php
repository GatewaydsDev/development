<?php

use App\Models\Project;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffExtractedItem;
use App\Models\TakeoffOpening;
use App\Models\User;
use App\Models\UserLevel;

test('the analysis dashboard reports the project and the door schedule', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Yonkers school',
        'priority' => 'normal',
        'site_city' => 'Yonkers',
        'site_state' => 'NY',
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
        'original_filename' => 'A-910 Door Schedule.pdf',
        'storage_path' => 'takeoffs/a910.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
    $run = TakeoffAnalysisRun::query()->create([
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'status' => 'completed',
        'pages_total' => 1,
        'pages_done' => 1,
        'created_by' => $user->id,
    ]);
    $run->pages()->create([
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'drawing_number' => 'A-910',
        'sheet_title' => 'Door schedule',
        'kinds' => ['door_schedule'],
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'drawing_number' => 'A-910',
        'schedule_row' => 3,
        'door_number' => '101',
        'width' => "3'-0\"",
        'height' => "7'-0\"",
        'door_material' => 'Hollow metal',
        'source_text' => '101 hollow metal',
        'field_origins' => ['door_number' => 'explicit', 'width' => 'explicit', 'height' => 'explicit'],
        'confidence' => 0.9100,
        'counted' => true,
    ]);

    $this->actingAs($user)
        ->get(route('admin.takeoffs.analysis', $takeoff))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Takeoffs/Analysis')
            ->where('report.overview.project_name', 'Yonkers school')
            ->where('report.overview.location', 'Yonkers, NY')
            ->where('report.overview.documents', 1)
            ->where('report.overview.sheets', 1)
            ->where('report.overview.status', 'Ready')
            ->where('report.quantity.openings', 1)
            ->where('report.quantity.leaves', 1)
            ->where('report.doors.0.door_number', '101')
            ->where('report.doors.0.drawing_number', 'A-910')
            ->where('report.doors.0.page', 1));

    $csv = $this->actingAs($user)
        ->get(route('admin.takeoffs.analysis.csv', $takeoff))
        ->assertOk();

    expect($csv->streamedContent())->toContain('101');
});

test('a door schedule that also lists hardware still shows its openings', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Yonkers school',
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
        'original_filename' => 'A-910 Door Schedule.pdf',
        'storage_path' => 'takeoffs/a910.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
    $run = TakeoffAnalysisRun::query()->create([
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'status' => 'completed',
        'pages_total' => 1,
        'pages_done' => 1,
        'created_by' => $user->id,
    ]);
    $run->pages()->create([
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'drawing_number' => 'A-910',
        'sheet_title' => 'Hardware schedule',
        'kinds' => ['hardware_schedule', 'door_schedule'],
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'door_number' => '100-1',
        'width' => "3'-0\"",
        'height' => "7'-2\"",
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);

    $this->actingAs($user)
        ->get(route('admin.takeoffs.analysis', $takeoff))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('report.quantity.openings', 1)
            ->where('report.doors.0.door_number', '100-1'));
});

test('schedule openings stay on the door schedule when the page is not titled door schedule', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Yonkers school',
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
        'storage_path' => 'takeoffs/a601.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
    $run = TakeoffAnalysisRun::query()->create([
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'status' => 'completed',
        'pages_total' => 2,
        'pages_done' => 2,
        'created_by' => $user->id,
    ]);
    $run->pages()->create([
        'takeoff_document_id' => $document->id,
        'page_number' => 2,
        'drawing_number' => 'A-601',
        'sheet_title' => 'Opening schedule continued',
        'kinds' => [],
    ]);
    $run->pages()->create([
        'takeoff_document_id' => $document->id,
        'page_number' => 3,
        'drawing_number' => 'A-101',
        'sheet_title' => 'First floor plan',
        'kinds' => ['drawing_detail'],
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 2,
        'door_number' => 'D12',
        'width' => "3'-0\"",
        'height' => "7'-0\"",
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 3,
        'door_number' => 'D12',
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => false,
    ]);

    $this->actingAs($user)
        ->get(route('admin.takeoffs.analysis', $takeoff))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('report.quantity.openings', 1)
            ->where('report.doors', fn ($doors) => collect($doors)->pluck('door_number')->all() === ['D12']
                && collect($doors)->pluck('page')->all() === [2]));
});

test('approve all marks every opening on this takeoff', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'permission_overrides' => ['update-takeoffs' => true, 'view-takeoffs' => true],
    ]);
    $project = Project::create([
        'name' => 'Yonkers school',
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
        'original_filename' => 'A-910 Door Schedule.pdf',
        'storage_path' => 'takeoffs/a910.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
    $run = TakeoffAnalysisRun::query()->create([
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'status' => 'completed',
        'pages_total' => 1,
        'pages_done' => 1,
        'created_by' => $user->id,
    ]);
    $first = TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'door_number' => '101',
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);
    $second = TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'door_number' => '102',
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);

    $this->actingAs($user)
        ->patchJson(route('admin.takeoffs.extracted-items.verify-many', $takeoff), [
            'verification_status' => 'verified',
            'items' => [$first->uuid, $second->uuid],
        ])
        ->assertOk()
        ->assertJsonPath('updated', 2);

    expect($first->fresh()->verification_status)->toBe('verified')
        ->and($second->fresh()->verification_status)->toBe('verified');
});

test('approved schedule openings replace the openings already on the takeoff', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'permission_overrides' => ['update-takeoffs' => true, 'view-takeoffs' => true],
    ]);
    $project = Project::create([
        'name' => 'Yonkers school',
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
    $kept = $takeoff->openings()->create([
        'tag' => '101',
        'opening_type' => 'door',
        'quantity' => 1,
        'width' => '40.000',
        'notes' => 'Measured on site',
        'sort_order' => 1,
    ]);
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-910 Door Schedule.pdf',
        'storage_path' => 'takeoffs/a910.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
    $run = TakeoffAnalysisRun::query()->create([
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'status' => 'completed',
        'pages_total' => 1,
        'pages_done' => 1,
        'created_by' => $user->id,
    ]);
    $run->pages()->create([
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'drawing_number' => 'A-910',
        'sheet_title' => 'Door schedule',
        'kinds' => ['door_schedule'],
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'door_number' => '101',
        'opening_width' => "3'-0\"",
        'height' => "7'-0\"",
        'door_material' => 'Hollow metal',
        'verification_status' => 'verified',
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'door_number' => '102',
        'opening_width' => "3'-0\"",
        'height' => "7'-2\"",
        'door_material' => 'SST',
        'hardware_set' => '12',
        'fire_rating' => '2 HR',
        'verification_status' => 'verified',
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);
    TakeoffExtractedItem::query()->create([
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'door_number' => '103',
        'verification_status' => 'needs_review',
        'field_origins' => ['door_number' => 'explicit'],
        'counted' => true,
    ]);

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.analysis.openings.store', $takeoff), [])
        ->assertOk()
        ->assertJsonPath('created', 2)
        ->assertJsonPath('removed', 1)
        ->assertJsonPath('created_tags', ['101', '102']);

    $replaced = TakeoffOpening::query()->where('takeoff_id', $takeoff->id)->where('tag', '101')->first();
    $added = TakeoffOpening::query()->where('takeoff_id', $takeoff->id)->where('tag', '102')->first();

    expect(TakeoffOpening::query()->whereKey($kept->id)->exists())->toBeFalse()
        ->and($replaced)->not->toBeNull()
        ->and($replaced->notes)->not->toBe('Measured on site')
        ->and((float) $replaced->width)->toBe(36.0)
        ->and($added)->not->toBeNull()
        ->and((float) $added->width)->toBe(36.0)
        ->and((float) $added->height)->toBe(86.0)
        ->and($added->hardware_set)->toBe('12')
        ->and($added->fire_requirement)->toBe('2 HR')
        ->and($added->product_category)->toBe('SST')
        ->and(TakeoffOpening::query()->where('takeoff_id', $takeoff->id)->where('tag', '103')->exists())->toBeFalse()
        ->and(TakeoffOpening::query()->where('takeoff_id', $takeoff->id)->count())->toBe(2);
});
