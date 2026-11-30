<?php

use App\Models\Contractor;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffExtractedItem;
use App\Models\TakeoffRfqLine;
use App\Models\User;
use App\Models\UserLevel;

test('verified openings become editable manufacturer rfq packages', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $contractor = Contractor::query()->firstOrCreate(['name' => 'Krieger']);
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $project->contractors()->syncWithoutDetaching([$contractor->id]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-601 Door Schedule.pdf',
        'storage_path' => 'takeoffs/rfq.pdf',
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
        'drawing_number' => 'A-601',
        'sheet_title' => 'Door schedule',
        'kinds' => ['door_schedule'],
    ]);
    $verified = [
        'analysis_run_id' => $run->id,
        'takeoff_id' => $takeoff->id,
        'takeoff_document_id' => $document->id,
        'page_number' => 1,
        'drawing_number' => 'A-601',
        'field_origins' => ['door_number' => 'verified'],
        'verification_status' => 'verified',
        'counted' => true,
    ];
    TakeoffExtractedItem::query()->create([
        ...$verified,
        'door_number' => '101',
        'door_type' => 'Pair',
        'door_material' => 'Hollow metal',
        'width' => "6'-0\"",
        'height' => "7'-0\"",
        'hardware_set' => 'HW-1',
        'specification_section' => '08 11 13',
        'inactive_leaf_width' => "3'-0\"",
        'active_leaf_width' => "3'-0\"",
    ]);
    TakeoffExtractedItem::query()->create([
        ...$verified,
        'door_number' => '201',
        'door_type' => 'Blast door',
        'door_material' => 'Steel',
        'width' => "3'-0\"",
        'height' => "7'-0\"",
    ]);
    TakeoffExtractedItem::query()->create([
        ...$verified,
        'door_number' => '301',
        'door_material' => 'Stainless steel',
        'verification_status' => 'unverified',
        'width' => "3'-0\"",
        'height' => "7'-0\"",
    ]);

    $this->actingAs($user)
        ->postJson(route('admin.takeoffs.rfq.store', $takeoff))
        ->assertOk()
        ->assertJsonPath('packages', 2);

    $line = TakeoffRfqLine::query()->where('takeoff_id', $takeoff->id)->whereJsonContains('door_numbers', '101')->firstOrFail();

    expect($line->quantity)->toBe(1)
        ->and($line->leaf_quantity)->toBe(2)
        ->and($line->hardware)->toBe('HW-1')
        ->and(TakeoffRfqLine::query()->whereJsonContains('door_numbers', '301')->exists())->toBeFalse();

    $this->actingAs($user)
        ->patchJson(route('admin.takeoffs.rfq-lines.update', [$takeoff, $line]), [
            'dimensions' => "6'-0\" x 7'-0\"",
            'material' => 'Hollow metal',
            'hardware' => 'HW-4',
        ])
        ->assertOk();

    expect($line->fresh()->hardware)->toBe('HW-4')
        ->and($line->fresh()->dimensions)->toBe("6'-0\" x 7'-0\"");

    $this->actingAs($user)
        ->post(route('admin.takeoffs.rfq.quotation', [$takeoff, $line->package]), [
            'contractor_id' => $contractor->id,
        ])
        ->assertRedirect();

    $quotation = Quotation::query()->where('project_id', $project->id)->firstOrFail();

    expect($quotation->title)->toBe('RFQ — Hollow metal doors')
        ->and($quotation->lineItems()->first()->description)->toContain('101')
        ->and((float) $quotation->lineItems()->first()->quantity)->toBe(2.0);
});
