<?php

use App\Models\ClientCompany;
use App\Models\Contractor;
use App\Models\DailyOshaMeeting;
use App\Models\DailyOshaMeetingAttendee;
use App\Models\InternalMessage;
use App\Models\OshaSection;
use App\Models\Project;
use App\Models\ProjectAddendum;
use App\Models\ProjectContract;
use App\Models\Quotation;
use App\Models\Takeoff;
use App\Models\TakeoffDocument;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function privateAccessLevel(string $name): UserLevel
{
    $level = UserLevel::firstOrCreate(['name' => $name]);
    $level->forceFill(['permissions' => $level->defaultPermissions()])->save();

    return $level;
}

function privateAccessClient(ClientCompany $company): User
{
    $user = User::factory()->create([
        'level_id' => privateAccessLevel(UserLevel::CLIENT_MANAGER)->id,
        'permission_overrides' => [
            'view-projects' => true,
            'view-quotations' => true,
            'view-contracts' => true,
            'view-osha-sections' => true,
            'view-takeoffs' => true,
        ],
    ]);
    $company->users()->attach($user->id, ['is_master' => false, 'all_projects' => true]);

    return $user;
}

test('a client cannot open another company project drawing quote contract or signature', function () {
    $owner = User::factory()->create([
        'level_id' => privateAccessLevel(UserLevel::ADMIN)->id,
    ]);
    $home = ClientCompany::create(['name' => 'Home Co']);
    $other = ClientCompany::create(['name' => 'Other Co']);
    $project = Project::create(['name' => 'Other job', 'created_by' => $owner->id]);
    $project->forceFill(['client_company_id' => $other->id])->save();
    $client = privateAccessClient($home);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Other drawings',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $owner->id,
    ]);
    $document = TakeoffDocument::create([
        'takeoff_id' => $takeoff->id,
        'original_filename' => 'plan.pdf',
        'storage_path' => 'takeoffs/plan.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $owner->id,
    ]);
    $contractor = Contractor::query()->firstOrCreate(['name' => 'Harbor Facilities']);
    $quotation = Quotation::create([
        'contractor_id' => $contractor->id,
        'project_id' => $project->id,
        'title' => 'Other quote',
        'status' => 'draft',
        'created_by' => $owner->id,
    ]);
    $contract = ProjectContract::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'title' => 'Other contract',
        'status' => 'draft',
    ]);
    $topic = OshaSection::create([
        'title' => 'Ladders',
        'osha_code' => '1926.1053',
        'content' => '<p>Inspect the ladder.</p>',
        'installation_types' => ['Overhead Doors'],
        'is_active' => true,
        'created_by' => $owner->id,
    ]);
    $meeting = DailyOshaMeeting::create([
        'meeting_date' => '2026-12-09',
        'project_id' => $project->id,
        'foreman_id' => $owner->id,
        'osha_section_id' => $topic->id,
        'created_by' => $owner->id,
    ]);
    $attendee = DailyOshaMeetingAttendee::create([
        'daily_osha_meeting_id' => $meeting->id,
        'sort_order' => 1,
        'employee_name' => 'Ana Silva',
        'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
        'signed_at' => now(),
    ]);

    $this->actingAs($client)
        ->get(route('portal.projects.show', $project))
        ->assertNotFound();

    $this->actingAs($client)
        ->get(route('admin.projects.show', $project))
        ->assertForbidden();

    $this->actingAs($client)
        ->get(route('admin.takeoffs.documents.show', [$takeoff, $document]))
        ->assertForbidden();

    $this->actingAs($client)
        ->get(route('admin.quotations.show', $quotation))
        ->assertForbidden();

    $this->actingAs($client)
        ->get(route('admin.contracts.show', $contract))
        ->assertForbidden();

    $this->actingAs($client)
        ->get(route('admin.osha-meetings.signatures.show', [$meeting, $attendee]))
        ->assertNotFound();
});

test('a drawing from another takeoff returns not found', function () {
    $owner = User::factory()->create([
        'level_id' => privateAccessLevel(UserLevel::ADMIN)->id,
    ]);
    $project = Project::create(['name' => 'Dock doors', 'created_by' => $owner->id]);
    $first = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'First',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $owner->id,
    ]);
    $second = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Second',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $owner->id,
    ]);
    $document = TakeoffDocument::create([
        'takeoff_id' => $second->id,
        'original_filename' => 'plan.pdf',
        'storage_path' => 'takeoffs/plan.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'document_type' => 'drawing',
        'uploaded_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(route('admin.takeoffs.documents.show', [$first, $document]))
        ->assertNotFound();
});

test('a chat file stays with the people in that conversation', function () {
    $level = privateAccessLevel(UserLevel::ADMIN);
    $chat = ['level_id' => $level->id, 'permission_overrides' => ['use-internal-chat' => true]];
    $sender = User::factory()->create($chat);
    $recipient = User::factory()->create($chat);
    $outsider = User::factory()->create($chat);
    $message = InternalMessage::query()->create([
        'user_id' => $sender->id,
        'recipient_id' => $recipient->id,
        'body' => 'See the drawing.',
    ]);
    $attachment = $message->attachments()->create([
        'path' => 'internal-chat/'.$message->id.'/'.Str::uuid().'.pdf',
        'original_name' => 'plan.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'is_image' => false,
    ]);

    $this->actingAs($outsider)
        ->get(route('internal-chat.file', $attachment))
        ->assertForbidden();
});

test('public copies of project files move to private storage', function () {
    Storage::fake('public');
    Storage::fake('local');
    $owner = User::factory()->create();
    $project = Project::create(['name' => 'Dock doors', 'created_by' => $owner->id]);
    $relative = 'project-addendums/'.$project->id.'/file.pdf';
    Storage::disk('public')->put($relative, 'pdf-bytes');
    $addendum = ProjectAddendum::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'number' => '1',
        'document_path' => 'storage/'.$relative,
        'document_name' => 'file.pdf',
    ]);

    $missing = ProjectAddendum::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'number' => '2',
        'document_path' => 'project-addendums/'.$project->id.'/missing.pdf',
        'document_name' => 'missing.pdf',
    ]);
    $conflict = 'project-addendums/'.$project->id.'/conflict.pdf';
    Storage::disk('public')->put($conflict, 'public-bytes');
    Storage::disk('local')->put($conflict, 'private-bytes');
    $conflicted = ProjectAddendum::create([
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'number' => '3',
        'document_path' => $conflict,
        'document_name' => 'conflict.pdf',
    ]);

    $this->artisan('files:migrate-to-private --dry-run')
        ->expectsOutputToContain('Would copy')
        ->expectsOutputToContain('Missing')
        ->assertSuccessful();

    expect($addendum->fresh()->document_path)->toBe('storage/'.$relative)
        ->and(Storage::disk('public')->exists($relative))->toBeTrue()
        ->and(Storage::disk('local')->exists($relative))->toBeFalse()
        ->and(Storage::disk('public')->get($conflict))->toBe('public-bytes')
        ->and(Storage::disk('local')->get($conflict))->toBe('private-bytes');

    $this->artisan('files:migrate-to-private')->assertSuccessful();

    expect($addendum->fresh()->document_path)->toBe($relative)
        ->and(Storage::disk('local')->get($relative))->toBe('pdf-bytes')
        ->and(Storage::disk('public')->exists($relative))->toBeFalse()
        ->and($missing->fresh()->document_path)->toBe('project-addendums/'.$project->id.'/missing.pdf')
        ->and(Storage::disk('public')->get($conflict))->toBe('public-bytes')
        ->and(Storage::disk('local')->get($conflict))->toBe('private-bytes')
        ->and($conflicted->fresh()->document_path)->toBe($conflict);

    $this->artisan('files:migrate-to-private')->assertSuccessful();

    expect(Storage::disk('local')->get($relative))->toBe('pdf-bytes')
        ->and(Storage::disk('public')->exists($relative))->toBeFalse();
});
