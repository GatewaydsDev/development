<?php

use App\Models\ContactDirectory\ContactCompany;
use App\Models\Project;
use App\Models\Takeoff;
use App\Models\TakeoffDocument;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use App\Support\NdaAccess;
use Illuminate\Support\Facades\Storage;

function ndaLevel(string $name): UserLevel
{
    $level = UserLevel::firstOrCreate(['name' => $name]);
    $level->forceFill(['permissions' => $level->defaultPermissions()])->save();

    return $level;
}

function ndaUser(string $level = UserLevel::ADMIN): User
{
    return User::factory()->create([
        'level_id' => ndaLevel($level)->id,
        'permission_overrides' => [
            'view-projects' => true,
            'view-takeoffs' => true,
            'create-takeoffs' => true,
            'view-takeoff-pricing' => true,
            'manage-contacts-directory' => true,
            'view-contacts-directory' => true,
        ],
    ]);
}

test('an nda project stays closed until the user is on the whitelist', function () {
    $user = ndaUser();
    $admin = ndaUser(UserLevel::SUPER_ADMIN);
    $project = Project::create([
        'name' => 'Sealed hangar',
        'priority' => 'normal',
        'created_by' => $admin->id,
        'is_nda' => true,
    ]);

    $this->actingAs($user)
        ->get(route('admin.projects.show', $project))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.projects.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('projects.data', []));

    NdaAccess::sync($project, [$user->id]);

    $this->actingAs($user)
        ->get(route('admin.projects.show', $project))
        ->assertOk();

    expect(UserActivity::query()->where('user_id', $user->id)->where('action', 'viewed nda record')->exists())->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.projects.show', $project))
        ->assertOk();
});

test('a new project under an nda company defaults to nda and its drawing stays private', function () {
    Storage::fake('local');
    $user = ndaUser();
    $company = ContactCompany::create([
        'name' => 'Quiet client',
        'is_nda' => true,
    ]);
    $project = Project::create([
        'name' => 'Quiet job',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
    $project->contactCompanies()->attach($company->id);
    NdaAccess::inheritOntoProject($project->fresh());

    expect($project->fresh()->is_nda)->toBeTrue();

    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Quiet drawings',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
        'is_nda' => true,
    ]);
    Storage::disk('local')->put('takeoffs/quiet.pdf', '%PDF-1.4');
    $document = TakeoffDocument::create([
        'takeoff_id' => $takeoff->id,
        'original_filename' => 'quiet.pdf',
        'storage_path' => 'takeoffs/quiet.pdf',
        'mime' => 'application/pdf',
        'size' => 8,
        'document_type' => 'drawing',
        'uploaded_by' => $user->id,
    ]);
    $outsider = ndaUser();

    $this->actingAs($outsider)
        ->get(route('admin.takeoffs.show', $takeoff))
        ->assertForbidden();

    $this->actingAs($outsider)
        ->get(route('admin.takeoffs.documents.show', [$takeoff, $document]))
        ->assertForbidden();

    NdaAccess::sync($takeoff, [$outsider->id]);

    $this->actingAs($outsider)
        ->get(route('admin.takeoffs.documents.show', [$takeoff, $document]))
        ->assertOk();
});

test('a confidential company is hidden from people who are not on its list', function () {
    $user = ndaUser();
    $company = ContactCompany::create([
        'name' => 'Sealed company',
        'is_nda' => true,
    ]);

    $this->actingAs($user)
        ->get(route('contact-directory.companies.show', $company))
        ->assertForbidden();

    NdaAccess::sync($company, [$user->id]);

    $this->actingAs($user)
        ->get(route('contact-directory.companies.show', $company))
        ->assertOk();
});

test('sending a supplier request for an nda takeoff requires confirmation', function () {
    $user = ndaUser();
    $project = Project::create([
        'name' => 'Sealed quote job',
        'priority' => 'normal',
        'created_by' => $user->id,
        'is_nda' => true,
    ]);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Sealed quote',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
        'is_nda' => true,
    ]);

    $this->actingAs($user)
        ->post(route('admin.supplier-quotations.send'), [
            'subject' => 'Quote request',
            'body' => 'Please price the attached drawing.',
            'recipients' => ['vendor@example.com'],
            'takeoff_id' => $takeoff->id,
        ])
        ->assertSessionHasErrors('nda_confirmed');
});
