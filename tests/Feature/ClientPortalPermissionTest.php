<?php

use App\Models\ClientCompany;
use App\Models\Contractor;
use App\Models\DailyTask;
use App\Models\DailyTaskCompletion;
use App\Models\EmployeeWorkSchedule;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\ClientPortalAccess;
use App\Support\UserLevelAccess;
use App\Support\UserLevelCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function clientPermissionLevel(string $name): UserLevel
{
    UserLevelCatalog::seed();
    $level = UserLevel::query()->where('name', $name)->firstOrFail();
    $level->forceFill([
        'permissions' => $level->defaultPermissions(),
        'mobile_permissions' => $level->defaultPermissions(),
        'scope' => UserLevel::SCOPE_CLIENT,
    ])->save();

    return $level->fresh();
}

function clientPermissionMember(ClientCompany $company, string $levelName, bool $allProjects = true): User
{
    $user = User::factory()->create([
        'level_id' => clientPermissionLevel($levelName)->id,
    ]);
    $company->users()->attach($user->id, ['is_master' => false, 'all_projects' => $allProjects]);

    return $user;
}

function clientPermissionProject(ClientCompany $company, string $name): Project
{
    $project = Project::create(['name' => $name]);
    $project->forceFill(['client_company_id' => $company->id])->save();

    return $project;
}

test('client viewer coordinator and approver keep website and mobile gates in parity', function () {
    UserLevelCatalog::syncClientPermissions();

    foreach ([UserLevel::CLIENT, UserLevel::CLIENT_VIEWER, UserLevel::CLIENT_COORDINATOR, UserLevel::CLIENT_APPROVER] as $name) {
        $level = UserLevel::query()->where('name', $name)->firstOrFail();

        expect($level->permissions)->toBe($level->mobile_permissions)
            ->and($level->hasPermission('view-assigned-projects'))->toBeTrue()
            ->and($level->hasPermission('view-client-job-progress'))->toBeTrue()
            ->and($level->hasPermission('view-project-photos'))->toBeTrue()
            ->and(config('access.permissions.view-assigned-projects.group'))->toBe('Projects')
            ->and(config('access.permissions.view-assigned-projects.name'))->toBe('See my project')
            ->and(config('access.permissions.view-project-photos.name'))->toBe('Project pictures')
            ->and(config('access.permissions.view-client-job-progress.name'))->toBe('Job progression')
            ->and($level->hasPermission('view-document-scanner'))->toBeFalse()
            ->and($level->hasPermission('view-takeoffs'))->toBeFalse()
            ->and($level->hasPermission('view-job-progress'))->toBeFalse()
            ->and($level->hasMobilePermission('view-project-photos'))->toBeTrue()
            ->and($level->hasMobilePermission('view-takeoffs'))->toBeFalse();
    }

    $viewer = UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->firstOrFail();
    $coordinator = UserLevel::query()->where('name', UserLevel::CLIENT_COORDINATOR)->firstOrFail();
    $approver = UserLevel::query()->where('name', UserLevel::CLIENT_APPROVER)->firstOrFail();

    expect($viewer->hasPermission('upload-project-photos'))->toBeFalse()
        ->and($coordinator->hasPermission('upload-project-photos'))->toBeTrue()
        ->and($coordinator->hasPermission('post-project-inquiries'))->toBeTrue()
        ->and($coordinator->hasPermission('manage-client-team'))->toBeFalse()
        ->and($approver->hasPermission('manage-client-team'))->toBeTrue()
        ->and($approver->hasPermission('view-client-quotations'))->toBeTrue()
        ->and($approver->hasPermission('approve-client-quotations'))->toBeTrue();
});

test('a client viewer can open assigned projects progress and visible photos', function () {
    Storage::fake('local');
    $company = ClientCompany::create(['name' => 'Viewer Co']);
    $project = clientPermissionProject($company, 'Viewer Tower');
    $viewer = clientPermissionMember($company, UserLevel::CLIENT_VIEWER);
    $foreman = User::factory()->create();

    $schedule = EmployeeWorkSchedule::create([
        'project_id' => $project->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->toDateString(),
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
        'foreman_user_id' => $foreman->id,
    ]);
    $task = DailyTask::create(['title' => 'Hang doors', 'is_active' => true]);
    $schedule->dailyTasks()->attach($task->id);
    $completion = DailyTaskCompletion::create([
        'daily_task_id' => $task->id,
        'user_id' => $foreman->id,
        'employee_work_schedule_id' => $schedule->id,
        'work_date' => now()->toDateString(),
        'status' => DailyTaskCompletion::STATUS_IN_PROGRESS,
        'progress' => 25,
    ]);
    Storage::disk('local')->put('daily-task-photos/visible.jpg', 'img');
    $visible = $completion->photos()->create([
        'path' => 'daily-task-photos/visible.jpg',
        'original_name' => 'visible.jpg',
        'client_visible' => true,
        'is_draft' => false,
    ]);
    Storage::disk('local')->put('daily-task-photos/hidden.jpg', 'img');
    $hidden = $completion->photos()->create([
        'path' => 'daily-task-photos/hidden.jpg',
        'original_name' => 'hidden.jpg',
        'client_visible' => false,
        'is_draft' => false,
    ]);

    $this->actingAs($viewer)->get(route('portal.index'))->assertOk();
    $this->actingAs($viewer)->get(route('portal.projects.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Show')
            ->has('progress.photos', 1)
            ->where('progress.photos.0.uuid', $visible->uuid)
            ->where('canUploadPhotos', false)
            ->where('canPostInquiry', false)
            ->where('canManageTeam', false));
    $this->actingAs($viewer)->get(route('portal.photos.show', $visible))->assertOk();
    $this->actingAs($viewer)->get(route('portal.photos.show', $hidden))->assertNotFound();
});

test('a client viewer is forbidden from internal routes and gates', function () {
    $company = ClientCompany::create(['name' => 'Denied Co']);
    $viewer = clientPermissionMember($company, UserLevel::CLIENT_VIEWER);

    $this->actingAs($viewer)->get(route('admin.projects.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.job-progress.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.drawing-scans.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.addendum-readings.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.takeoffs.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.osha-meetings.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.expenses.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.user-activities.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin.quotations.index'))->assertForbidden();

    expect($viewer->hasPermission('view-document-scanner'))->toBeFalse()
        ->and($viewer->hasPermission('view-takeoffs'))->toBeFalse()
        ->and($viewer->can('view-projects'))->toBeFalse();
});

test('cross company project and photo access is hidden', function () {
    Storage::fake('local');
    $alpha = ClientCompany::create(['name' => 'Alpha Co']);
    $beta = ClientCompany::create(['name' => 'Beta Co']);
    $alphaProject = clientPermissionProject($alpha, 'Alpha Job');
    $betaProject = clientPermissionProject($beta, 'Beta Job');
    $viewer = clientPermissionMember($alpha, UserLevel::CLIENT_VIEWER);
    $foreman = User::factory()->create();
    $schedule = EmployeeWorkSchedule::create([
        'project_id' => $betaProject->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->toDateString(),
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
        'foreman_user_id' => $foreman->id,
    ]);
    $task = DailyTask::create(['title' => 'Secret work', 'is_active' => true]);
    $completion = DailyTaskCompletion::create([
        'daily_task_id' => $task->id,
        'user_id' => $foreman->id,
        'employee_work_schedule_id' => $schedule->id,
        'work_date' => now()->toDateString(),
        'status' => DailyTaskCompletion::STATUS_COMPLETED,
    ]);
    Storage::disk('local')->put('daily-task-photos/beta.jpg', 'img');
    $photo = $completion->photos()->create([
        'path' => 'daily-task-photos/beta.jpg',
        'original_name' => 'beta.jpg',
    ]);

    expect(ClientPortalAccess::canViewProject($viewer, $alphaProject))->toBeTrue()
        ->and(ClientPortalAccess::canViewProject($viewer, $betaProject))->toBeFalse();

    $this->actingAs($viewer)->get(route('portal.projects.show', $betaProject))->assertNotFound();
    $this->actingAs($viewer)->get(route('portal.photos.show', $photo))->assertNotFound();
});

test('a coordinator can upload photos and post inquiries while a viewer cannot', function () {
    Storage::fake('local');
    $company = ClientCompany::create(['name' => 'Coord Co']);
    $project = clientPermissionProject($company, 'Coord Job');
    $coordinator = clientPermissionMember($company, UserLevel::CLIENT_COORDINATOR);
    $viewer = clientPermissionMember($company, UserLevel::CLIENT_VIEWER);

    $this->actingAs($viewer)->post(route('portal.photos.store', $project), [
        'photo' => UploadedFile::fake()->image('site.jpg'),
    ])->assertForbidden();
    $this->actingAs($viewer)->post(route('portal.inquiries.store', $project), [
        'body' => 'Need an update',
    ])->assertForbidden();

    $this->actingAs($coordinator)->post(route('portal.photos.store', $project), [
        'photo' => UploadedFile::fake()->image('site.jpg'),
        'caption' => 'Lobby opening',
    ])->assertRedirect();
    $this->actingAs($coordinator)->post(route('portal.inquiries.store', $project), [
        'body' => 'Please confirm the hardware finish.',
    ])->assertRedirect();

    $this->actingAs($coordinator)->get(route('portal.projects.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canUploadPhotos', true)
            ->where('canPostInquiry', true)
            ->has('progress.photos', 1)
            ->has('inquiries', 1));
});

test('an approver can review and approve a scoped quotation', function () {
    $company = ClientCompany::create(['name' => 'Approver Co']);
    $project = clientPermissionProject($company, 'Approver Job');
    $other = clientPermissionProject(ClientCompany::create(['name' => 'Other Co']), 'Other Job');
    $approver = clientPermissionMember($company, UserLevel::CLIENT_APPROVER);
    $viewer = clientPermissionMember($company, UserLevel::CLIENT_VIEWER);
    $contractor = Contractor::query()->firstOrCreate(['name' => 'Harbor Facilities']);
    $admin = User::factory()->create();

    $quotation = Quotation::create([
        'contractor_id' => $contractor->id,
        'project_id' => $project->id,
        'title' => 'Door package',
        'status' => 'sent',
        'quoted_at' => now()->toDateString(),
        'created_by' => $admin->id,
    ]);
    $foreign = Quotation::create([
        'contractor_id' => $contractor->id,
        'project_id' => $other->id,
        'title' => 'Other package',
        'status' => 'sent',
        'quoted_at' => now()->toDateString(),
        'created_by' => $admin->id,
    ]);

    $this->actingAs($viewer)->post(route('portal.quotations.approve', $quotation))->assertForbidden();
    $this->actingAs($approver)->get(route('portal.projects.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewQuotations', true)
            ->where('canApproveQuotations', true)
            ->has('quotations', 1));
    $this->actingAs($approver)->post(route('portal.quotations.approve', $foreign))->assertNotFound();
    $this->actingAs($approver)->post(route('portal.quotations.approve', $quotation))->assertRedirect();

    expect($quotation->fresh()->status)->toBe('accepted');
});

test('access control cannot attach internal gates to a client level', function () {
    $level = clientPermissionLevel(UserLevel::CLIENT_VIEWER);
    $normalized = UserLevelAccess::normalize([
        'view-client-portal' => true,
        'view-assigned-projects' => true,
        'view-document-scanner' => true,
        'view-takeoffs' => true,
        'view-osha-sections' => true,
        'manage-expenses' => true,
        'view-users' => true,
    ], $level);

    expect($normalized['view-client-portal'])->toBeTrue()
        ->and($normalized['view-assigned-projects'])->toBeTrue()
        ->and($normalized['view-document-scanner'])->toBeFalse()
        ->and($normalized['view-takeoffs'])->toBeFalse()
        ->and($normalized['view-osha-sections'])->toBeFalse()
        ->and($normalized['manage-expenses'])->toBeFalse()
        ->and($normalized['view-users'])->toBeFalse();
});

test('the access control matrix reports matching website and mobile counts for client levels', function () {
    UserLevelCatalog::syncClientPermissions();
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create([
        'level_id' => $adminLevel->id,
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $viewer = UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->firstOrFail();
    $expected = collect(config('access.permissions'))
        ->keys()
        ->filter(fn (string $permission): bool => $viewer->hasPermission($permission))
        ->count();

    $this->actingAs($admin)
        ->get(route('admin.access-control.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('levels', function ($levels) use ($expected): bool {
                $row = collect($levels)->firstWhere('name', UserLevel::CLIENT_VIEWER);

                return $row
                    && (int) $row['permissions_count'] === $expected
                    && (int) $row['mobile_count'] === $expected;
            }));

    $this->actingAs($admin)
        ->get(route('admin.access-control.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('permissions', function ($permissions): bool {
                $rows = collect($permissions)->keyBy('key');

                return ($rows['view-assigned-projects']['group'] ?? null) === 'Projects'
                    && ($rows['view-assigned-projects']['name'] ?? null) === 'See my project'
                    && ($rows['view-project-photos']['name'] ?? null) === 'Project pictures'
                    && ($rows['view-client-job-progress']['name'] ?? null) === 'Job progression';
            })
            ->where('levels', function ($levels): bool {
                $viewer = collect($levels)->firstWhere('name', UserLevel::CLIENT_VIEWER);
                $coordinator = collect($levels)->firstWhere('name', UserLevel::CLIENT_COORDINATOR);
                $approver = collect($levels)->firstWhere('name', UserLevel::CLIENT_APPROVER);

                return $viewer
                    && $viewer['client'] === true
                    && $viewer['permissions']['view-projects'] === false
                    && $viewer['permissions']['view-assigned-projects'] === true
                    && $viewer['permissions']['view-project-photos'] === true
                    && $viewer['permissions']['view-client-job-progress'] === true
                    && $viewer['permissions']['upload-project-photos'] === false
                    && $coordinator['permissions']['upload-project-photos'] === true
                    && $approver['permissions']['view-client-quotations'] === true
                    && $approver['mobile_permissions']['view-assigned-projects'] === true;
            }));
});
