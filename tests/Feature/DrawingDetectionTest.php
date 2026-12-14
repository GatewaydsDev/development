<?php

use App\Models\Project;
use App\Models\Takeoff;
use App\Models\TakeoffDocument;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\Documents\PdfTextLayout;
use Illuminate\Support\Facades\Storage;

test('a drawing page returns marks for the selected categories', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Lab',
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
    Storage::disk(config('takeoffs.disk'))->put('takeoffs/detection-test.pdf', "%PDF-1.4\n");
    $document = $takeoff->documents()->create([
        'original_filename' => 'A-101.pdf',
        'storage_path' => 'takeoffs/detection-test.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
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
                    ['text' => 'D1 3\'-0" x 7\'-0"', 'x' => 80, 'y' => 500],
                    ['text' => 'W2', 'x' => 200, 'y' => 400],
                    ['text' => 'STC 45 acoustic', 'x' => 300, 'y' => 300],
                    ['text' => 'MARK', 'x' => 40, 'y' => 700],
                ],
            ]];
        }
    });

    config(['takeoffs.detection_provider' => 'text']);

    $response = $this->actingAs($user)->postJson(route('admin.takeoffs.documents.detections', [$takeoff, $document]), [
        'page' => 1,
        'categories' => ['Doors', 'Windows', 'Acoustic Doors'],
    ]);

    $response->assertOk()
        ->assertJsonPath('provider', 'text')
        ->assertJsonPath('configured', true);

    $labels = collect($response->json('detections'))->pluck('label')->all();

    expect($labels)->toContain('D1')
        ->and($labels)->toContain('W2')
        ->and($response->json('detections.0.width'))->toEqual(36);
});

test('a vision read explains when no api key is configured', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $user = User::factory()->create(['level_id' => $level->id]);
    $project = Project::create([
        'name' => 'Lab',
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
    Storage::disk(config('takeoffs.disk'))->put('takeoffs/detection-missing.pdf', "%PDF-1.4\n");
    $document = TakeoffDocument::query()->create([
        'takeoff_id' => $takeoff->id,
        'original_filename' => 'A-102.pdf',
        'storage_path' => 'takeoffs/detection-missing.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);

    config([
        'takeoffs.detection_provider' => 'vision',
        'services.ai.base_url' => 'https://example.test/v1',
        'services.ai.vision_model' => 'vision',
        'services.ai.key' => '',
    ]);

    $this->actingAs($user)->postJson(route('admin.takeoffs.documents.detections', [$takeoff, $document]), [
        'page' => 1,
        'categories' => ['Doors'],
    ])->assertOk()
        ->assertJsonPath('configured', false)
        ->assertJsonPath('detections', []);
});
