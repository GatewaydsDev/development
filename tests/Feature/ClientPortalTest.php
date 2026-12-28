<?php

use App\Models\ClientCompany;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\DailyTask;
use App\Models\DailyTaskCompletion;
use App\Models\Employee;
use App\Models\EmployeeCheckIn;
use App\Models\EmployeeWorkSchedule;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\ClientPortalAccess;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function portalLevel(string $name): UserLevel
{
    $level = UserLevel::firstOrCreate(['name' => $name]);
    $level->forceFill(['permissions' => $level->defaultPermissions()])->save();

    return $level;
}

function portalCompany(string $name = 'Acme'): ClientCompany
{
    return ClientCompany::create(['name' => $name]);
}

function portalProject(string $name = 'Tower A', ?ClientCompany $company = null): Project
{
    $project = Project::create(['name' => $name]);

    if ($company) {
        $project->forceFill(['client_company_id' => $company->id])->save();
    }

    return $project;
}

/** Creates a company member: role is master, manager or viewer. */
function portalMember(ClientCompany $company, string $role = 'viewer', bool $allProjects = true): User
{
    $manager = $role !== 'viewer';
    $user = User::factory()->create([
        'level_id' => portalLevel($manager ? UserLevel::CLIENT_MANAGER : UserLevel::CLIENT)->id,
    ]);
    $company->users()->attach($user->id, ['is_master' => $role === 'master', 'all_projects' => $allProjects]);

    return $user;
}

test('a company user sees a project attached through the project company list', function () {
    $directory = ContactCompany::create(['name' => 'Alex G Barn Restoration']);
    $company = ClientCompany::create([
        'name' => 'Alex G Barn Restoration',
        'contact_company_id' => $directory->id,
    ]);
    $project = Project::create(['name' => 'Alex G Barn Restoration – Acoustic Openings']);
    $project->forceFill(['internal_notes' => 'Secret internal note'])->save();
    $project->contactCompanies()->attach($directory->id);
    $other = portalProject('Other job', portalCompany('Other co'));
    $marcos = User::factory()->create([
        'name' => 'Marcos',
        'email' => 'mar@email.com',
        'level_id' => portalLevel(UserLevel::CLIENT_ADMINISTRATOR)->id,
    ]);
    $company->users()->attach($marcos->id, ['is_master' => true, 'all_projects' => true]);
    $viewer = portalMember($company, 'viewer', allProjects: false);
    $admin = User::factory()->create([
        'is_master' => true,
        'level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id,
    ]);

    $this->actingAs($viewer)->get(route('portal.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('projects', 0));

    $this->actingAs($admin)
        ->post(route('admin.users.impersonate', $marcos))
        ->assertRedirect(route('dashboard'));

    $this->get(route('portal.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Index')
            ->has('projects', 1)
            ->where('projects.0.name', 'Alex G Barn Restoration – Acoustic Openings')
            ->where('company', 'Alex G Barn Restoration'));

    $show = $this->get(route('portal.projects.show', $project))->assertOk();
    expect($show->getContent())->not->toContain('Secret internal note');
    $this->get(route('portal.projects.show', $other))->assertNotFound();
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('stats.totalProjects', 1));
});

test('clients only see the projects of their company', function () {
    $company = portalCompany();
    $mine = portalProject('Mine', $company);
    $other = portalProject('Other', portalCompany('Other co'));
    $client = portalMember($company);

    $this->actingAs($client)->get(route('portal.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Index')
            ->has('projects', 1)
            ->where('projects.0.name', 'Mine')
            ->where('company', 'Acme'));

    $this->actingAs($client)->get(route('portal.projects.show', $mine))->assertOk();
    $this->actingAs($client)->get(route('portal.projects.show', $other))->assertNotFound();
});

test('delegated viewers only see the projects they were given', function () {
    $company = portalCompany();
    $first = portalProject('First', $company);
    $second = portalProject('Second', $company);
    $master = portalMember($company, 'master');
    $viewer = portalMember($company, 'viewer', allProjects: false);
    $viewer->clientProjects()->attach($first->id);

    $this->actingAs($master)->get(route('portal.index'))
        ->assertInertia(fn (Assert $page) => $page->has('projects', 2));
    $this->actingAs($viewer)->get(route('portal.index'))
        ->assertInertia(fn (Assert $page) => $page->has('projects', 1)->where('projects.0.name', 'First'));
    $this->actingAs($viewer)->get(route('portal.projects.show', $second))->assertNotFound();
});

test('clients cannot open the internal application', function () {
    $client = portalMember(portalCompany());

    $this->actingAs($client)->get(route('dashboard'))->assertForbidden();
    $this->actingAs($client)->get(route('admin.projects.index'))->assertForbidden();
});

test('a company master sees only that company on the dashboard and cannot open takeoffs', function () {
    $company = portalCompany('Alex G Barn Restoration');
    portalProject('Barn', $company);
    portalProject('Other job', portalCompany('Other co'));
    $master = portalMember($company, 'master');
    $master->forceFill([
        'permission_overrides' => ['view-takeoffs' => true, 'view-mailbox' => true],
        'mobile_permission_overrides' => ['view-mailbox' => true],
    ])->save();
    $manager = portalMember($company, 'manager');

    $this->actingAs($master)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.totalProjects', 1)
            ->where('charts.takeoffs', null)
            ->where('charts.bids', null)
            ->where('emailActivity', null)
            ->where('auth.companyMaster', true)
            ->where('auth.can.viewMailbox', false)
            ->where('auth.can.viewTakeoffs', false));

    $this->actingAs($manager)->get(route('dashboard'))->assertForbidden();
    $this->actingAs($master)->get(route('admin.takeoffs.index'))->assertForbidden();
    $this->actingAs($master)->get(route('mailbox.index', ['folder' => 'inbox']))->assertForbidden();
    $this->actingAs($master)->get(route('mailbox.index', ['folder' => 'sent']))->assertForbidden();
    $this->actingAs($master)->get(route('mailbox.index', ['folder' => 'archive']))->assertForbidden();
    $this->actingAs($master)->get(route('mailbox.index', ['compose' => 1]))->assertForbidden();
    $this->actingAs($master)->get(route('mailbox.unread'))->assertForbidden();
    $this->actingAs($manager)->get(route('mailbox.index', ['folder' => 'inbox']))->assertForbidden();
    expect($master->fresh()->hasMobilePermission('view-mailbox'))->toBeFalse();
});

test('a company master sees crew names, attendance, and progress without private details', function () {
    Storage::fake('local');
    $company = portalCompany('Alex G Barn Restoration');
    $project = portalProject('Barn', $company);
    $other = portalProject('Other job', portalCompany('Other co'));
    $master = portalMember($company, 'master');
    $manager = portalMember($company, 'manager');
    $projectManager = User::factory()->create(['name' => 'Elena Ruiz']);
    $project->forceFill(['project_manager_id' => $projectManager->id])->save();
    $worker = Employee::create([
        'first_name' => 'Maria',
        'last_name' => 'Silva',
        'phone_number' => '555-0100',
        'email' => 'maria@example.com',
    ]);
    $outsider = Employee::create([
        'first_name' => 'Secret',
        'last_name' => 'Worker',
        'phone_number' => '555-0199',
        'email' => 'secret@example.com',
    ]);

    $schedule = EmployeeWorkSchedule::create([
        'project_id' => $project->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDay()->toDateString(),
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
        'foreman_user_id' => $projectManager->id,
    ]);
    $schedule->employees()->attach($worker->id);
    EmployeeCheckIn::query()->create([
        'employee_id' => $worker->id,
        'project_id' => $project->id,
        'work_date' => now()->toDateString(),
        'checked_in_at' => now(),
        'latitude' => 40.1234,
        'longitude' => -75.5678,
    ]);

    $otherSchedule = EmployeeWorkSchedule::create([
        'project_id' => $other->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDay()->toDateString(),
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
    ]);
    $otherSchedule->employees()->attach($outsider->id);

    $task = DailyTask::create(['title' => 'Hang doors', 'is_active' => true]);
    $schedule->dailyTasks()->attach($task->id);
    $completion = DailyTaskCompletion::create([
        'daily_task_id' => $task->id,
        'user_id' => $projectManager->id,
        'employee_work_schedule_id' => $schedule->id,
        'work_date' => now()->toDateString(),
        'status' => DailyTaskCompletion::STATUS_IN_PROGRESS,
        'progress' => 40,
    ]);
    Storage::disk('local')->put('daily-task-photos/barn.jpg', 'img');
    $completion->photos()->create(['path' => 'daily-task-photos/barn.jpg', 'original_name' => 'barn.jpg']);

    $response = $this->actingAs($master)->get(route('portal.team.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('fieldWork.schedules.0.project', 'Barn')
            ->where('fieldWork.schedules.0.people', fn ($people) => collect($people)->contains(fn ($person) => $person['name'] === 'Elena Ruiz' && $person['role'] === 'Project manager')
                && collect($people)->contains(fn ($person) => $person['name'] === 'Maria Silva' && $person['role'] === 'Crew'))
            ->where('fieldWork.attendance.0.name', 'Maria Silva')
            ->where('fieldWork.attendance.0.status', 'Present')
            ->where('fieldWork.progress.0.overall_progress', 40)
            ->has('fieldWork.progress.0.photos', 1));

    expect($response->getContent())
        ->not->toContain('555-0100')
        ->not->toContain('maria@example.com')
        ->not->toContain('secret@example.com')
        ->not->toContain('Secret Worker')
        ->not->toContain('40.1234');

    $this->actingAs($manager)->get(route('portal.team.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('fieldWork', null));
});

test('team members cannot open the client portal', function () {
    $employee = User::factory()->create(['level_id' => portalLevel(UserLevel::EMPLOYEE)->id]);

    $this->actingAs($employee)->get(route('portal.index'))->assertForbidden();
});

test('the portal shows crew, progress and photos but no private data', function () {
    Storage::fake('local');
    $company = portalCompany();
    $project = portalProject('Tower A', $company);
    $client = portalMember($company);
    $foreman = User::factory()->create();
    $worker = Employee::create([
        'first_name' => 'Maria', 'last_name' => 'Silva', 'phone_number' => '555-0100', 'email' => 'maria@example.com',
    ]);

    $schedule = EmployeeWorkSchedule::create([
        'project_id' => $project->id,
        'starts_on' => now()->subDay()->toDateString(),
        'ends_on' => now()->addDay()->toDateString(),
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
        'foreman_user_id' => $foreman->id,
    ]);
    $schedule->employees()->attach($worker->id);

    $task = DailyTask::create(['title' => 'Hang doors', 'is_active' => true]);
    $schedule->dailyTasks()->attach($task->id);
    $completion = DailyTaskCompletion::create([
        'daily_task_id' => $task->id,
        'user_id' => $foreman->id,
        'employee_work_schedule_id' => $schedule->id,
        'work_date' => now()->toDateString(),
        'status' => DailyTaskCompletion::STATUS_IN_PROGRESS,
        'progress' => 40,
    ]);
    Storage::disk('local')->put('daily-task-photos/a.jpg', 'img');
    $photo = $completion->photos()->create(['path' => 'daily-task-photos/a.jpg', 'original_name' => 'a.jpg']);

    $response = $this->actingAs($client)->get(route('portal.projects.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Show')
            ->where('progress.overall_progress', 40)
            ->where('progress.is_working_today', true)
            ->where('progress.schedules.0.crew.0.name', 'Maria Silva')
            ->where('progress.tasks.0.title', 'Hang doors')
            ->has('progress.photos', 1)
            ->where('canManageTeam', false));

    expect($response->getContent())->not->toContain('555-0100');

    $this->actingAs($client)->get(route('portal.photos.show', $photo))->assertOk();
});

test('a client cannot open photos from another company', function () {
    Storage::fake('local');
    $client = portalMember(portalCompany());
    $other = portalProject('Other', portalCompany('Other co'));

    $schedule = EmployeeWorkSchedule::create([
        'project_id' => $other->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->toDateString(),
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
    ]);
    $task = DailyTask::create(['title' => 'Secret', 'is_active' => true]);
    $completion = DailyTaskCompletion::create([
        'daily_task_id' => $task->id,
        'user_id' => User::factory()->create()->id,
        'employee_work_schedule_id' => $schedule->id,
        'work_date' => now()->toDateString(),
        'status' => DailyTaskCompletion::STATUS_COMPLETED,
    ]);
    Storage::disk('local')->put('daily-task-photos/b.jpg', 'img');
    $photo = $completion->photos()->create(['path' => 'daily-task-photos/b.jpg', 'original_name' => 'b.jpg']);

    $this->actingAs($client)->get(route('portal.photos.show', $photo))->assertNotFound();
});

test('the master adds viewers and managers and delegates project access', function () {
    Notification::fake();
    $company = portalCompany();
    $first = portalProject('First', $company);
    portalProject('Second', $company);
    $master = portalMember($company, 'master');

    $this->actingAs($master)->post(route('portal.team.store'), [
        'name' => 'Pat Viewer',
        'email' => 'pat@example.com',
        'role' => 'viewer',
        'all_projects' => false,
        'project_uuids' => [$first->uuid],
    ])->assertSessionHasNoErrors();

    $pat = User::where('email', 'pat@example.com')->firstOrFail();
    expect($pat->level->name)->toBe(UserLevel::CLIENT_VIEWER)
        ->and($company->users()->whereKey($pat->id)->exists())->toBeTrue()
        ->and($pat->clientProjects()->pluck('projects.id')->all())->toBe([$first->id]);

    $this->actingAs($master)->post(route('portal.team.store'), [
        'name' => 'Mia Manager', 'email' => 'mia@example.com', 'role' => 'manager',
    ])->assertSessionHasNoErrors();
    expect(User::where('email', 'mia@example.com')->first()->level->name)->toBe(UserLevel::CLIENT_APPROVER);

    $this->actingAs($master)->patch(route('portal.team.update', $pat), [
        'role' => 'viewer', 'all_projects' => true,
    ])->assertSessionHasNoErrors();
    expect($pat->clientProjects()->count())->toBe(0);

    $this->actingAs($master)->delete(route('portal.team.destroy', $pat))->assertSessionHasNoErrors();
    expect($company->users()->whereKey($pat->id)->exists())->toBeFalse();
});

test('managers manage viewers but cannot create managers or touch the master', function () {
    Notification::fake();
    $company = portalCompany();
    portalProject('First', $company);
    $master = portalMember($company, 'master');
    $manager = portalMember($company, 'manager');
    $viewer = portalMember($company, 'viewer');

    $this->actingAs($manager)->post(route('portal.team.store'), [
        'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'role' => 'manager',
    ])->assertSessionHasNoErrors();
    expect(User::where('email', 'sneaky@example.com')->first()->level->name)->toBe(UserLevel::CLIENT_VIEWER);

    $this->actingAs($manager)->delete(route('portal.team.destroy', $master))->assertForbidden();
    $this->actingAs($manager)->delete(route('portal.team.destroy', $manager))->assertForbidden();
    $this->actingAs($manager)->delete(route('portal.team.destroy', $viewer))->assertSessionHasNoErrors();

    $otherManager = portalMember($company, 'manager');
    $this->actingAs($manager)->delete(route('portal.team.destroy', $otherManager))->assertForbidden();
    $this->actingAs($master)->delete(route('portal.team.destroy', $otherManager))->assertSessionHasNoErrors();
});

test('viewers and other companies cannot manage a team', function () {
    $company = portalCompany();
    $viewer = portalMember($company, 'viewer');
    $stranger = portalMember(portalCompany('Other'), 'master');
    $target = portalMember($company, 'viewer');

    $this->actingAs($viewer)->get(route('portal.team.index'))->assertForbidden();
    $this->actingAs($viewer)->post(route('portal.team.store'), [
        'name' => 'X', 'email' => 'x@example.com', 'role' => 'viewer',
    ])->assertForbidden();
    $this->actingAs($stranger)->delete(route('portal.team.destroy', $target))->assertForbidden();
    expect($company->users()->whereKey($target->id)->exists())->toBeTrue();
});

test('team emails and people from another company are refused', function () {
    $company = portalCompany();
    $master = portalMember($company, 'master');
    $team = User::factory()->create(['level_id' => portalLevel(UserLevel::EMPLOYEE)->id]);
    $foreign = portalMember(portalCompany('Other'), 'viewer');

    foreach ([$team->email, $foreign->email] as $email) {
        $this->actingAs($master)->post(route('portal.team.store'), [
            'name' => 'N', 'email' => $email, 'role' => 'viewer',
        ])->assertSessionHasErrors('email');
    }
});

test('project uuids from other companies cannot be delegated', function () {
    $master = portalMember(portalCompany(), 'master');
    $foreign = portalProject('Foreign', portalCompany('Other'));

    $this->actingAs($master)->post(route('portal.team.store'), [
        'name' => 'N', 'email' => 'n@example.com', 'role' => 'viewer',
        'all_projects' => false, 'project_uuids' => [$foreign->uuid],
    ])->assertSessionHasErrors('project_uuids.0');
});

test('administrators create a company with its master and unlink it', function () {
    Notification::fake();
    $admin = User::factory()->create(['level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id]);
    $project = portalProject();

    $this->actingAs($admin)->post(route('admin.projects.client-company.store', $project), [
        'company_name' => 'Acme Builders', 'name' => 'Owner Person', 'email' => 'owner@example.com',
    ])->assertSessionHasNoErrors();

    $project->refresh();
    $owner = User::where('email', 'owner@example.com')->firstOrFail();
    expect($project->clientCompany->name)->toBe('Acme Builders')
        ->and($owner->level->name)->toBe(UserLevel::CLIENT_APPROVER)
        ->and(ClientPortalAccess::isMaster($owner))->toBeTrue()
        ->and($owner->email_verified_at)->not->toBeNull();

    $this->actingAs($owner)->get(route('portal.projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page->where('canManageTeam', true));

    $this->actingAs($admin)->post(route('admin.projects.client-users.store', $project), [
        'name' => 'New Master', 'email' => 'master2@example.com', 'role' => 'master',
    ])->assertSessionHasNoErrors();
    expect(ClientPortalAccess::isMaster($owner->fresh()))->toBeFalse();

    $this->actingAs($admin)->delete(route('admin.projects.client-users.destroy', [$project, $owner]))
        ->assertSessionHasNoErrors();
    expect($project->clientCompany->users()->whereKey($owner->id)->exists())->toBeFalse();

    $this->actingAs($admin)->delete(route('admin.projects.client-company.destroy', $project))
        ->assertSessionHasNoErrors();
    expect($project->fresh()->client_company_id)->toBeNull();
});

test('administrators can link an existing company to another project', function () {
    $admin = User::factory()->create(['level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id]);
    $company = portalCompany();
    $project = portalProject('Second job');

    $this->actingAs($admin)->post(route('admin.projects.client-company.store', $project), [
        'client_company_uuid' => $company->uuid,
    ])->assertSessionHasNoErrors();

    expect($project->fresh()->client_company_id)->toBe($company->id);
});

test('non administrators cannot manage client access from the project', function () {
    $project = portalProject();
    $user = User::factory()->create(['level_id' => portalLevel(UserLevel::EMPLOYEE)->id]);

    $this->actingAs($user)
        ->post(route('admin.projects.client-users.store', $project), [
            'name' => 'A', 'email' => 'a@example.com', 'role' => 'viewer',
        ])
        ->assertForbidden();
});

test('clients land on the portal after signing in', function () {
    $client = portalMember(portalCompany());

    $this->post('/login', ['email' => $client->email, 'password' => 'password'])
        ->assertRedirect(route('portal.index'));
});

test('administrators set the company when creating and updating a client user', function () {
    Notification::fake();
    $admin = User::factory()->create(['level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id]);
    $company = portalCompany();
    $base = ['password' => 'Str0ng!Passw0rd#', 'password_confirmation' => 'Str0ng!Passw0rd#'];
    $client = portalLevel(UserLevel::CLIENT);
    $manager = portalLevel(UserLevel::CLIENT_MANAGER);

    $this->actingAs($admin)->post(route('admin.users.store'), [
        ...$base, 'name' => 'No Company', 'email' => 'nocompany@example.com', 'level_id' => $client->id,
    ])->assertSessionHasErrors('client_company_uuid');

    $this->actingAs($admin)->post(route('admin.users.store'), [
        ...$base, 'name' => 'Viewer', 'email' => 'viewer@example.com', 'level_id' => $client->id,
        'client_company_uuid' => $company->uuid,
    ])->assertSessionHasNoErrors();
    $viewer = User::where('email', 'viewer@example.com')->firstOrFail();
    expect(ClientPortalAccess::company($viewer)->id)->toBe($company->id);

    $this->actingAs($admin)->post(route('admin.users.store'), [
        ...$base, 'name' => 'Boss', 'email' => 'boss@example.com', 'level_id' => $manager->id,
        'client_company_name' => 'Brand New Co', 'client_company_master' => true,
    ])->assertSessionHasNoErrors();
    $boss = User::where('email', 'boss@example.com')->firstOrFail();
    expect(ClientPortalAccess::company($boss)->name)->toBe('Brand New Co')
        ->and(ClientPortalAccess::isMaster($boss))->toBeTrue();

    $this->actingAs($admin)->patch(route('admin.users.update', $viewer), [
        'name' => 'Viewer', 'email' => 'viewer@example.com', 'level_id' => $client->id,
        'client_company_uuid' => ClientPortalAccess::company($boss)->uuid,
    ])->assertSessionHasNoErrors();
    expect(ClientPortalAccess::company($viewer->fresh())->name)->toBe('Brand New Co');

    $this->actingAs($admin)->patch(route('admin.users.update', $viewer), [
        'name' => 'Viewer', 'email' => 'viewer@example.com', 'level_id' => portalLevel(UserLevel::EMPLOYEE)->id,
    ])->assertSessionHasNoErrors();
    expect(ClientPortalAccess::company($viewer->fresh()))->toBeNull();
});

test('administrators add and remove users under a company from the user screen', function () {
    Notification::fake();
    $admin = User::factory()->create(['level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id]);
    $company = portalCompany();
    $master = portalMember($company, 'master');

    $this->actingAs($admin)->get(route('admin.users.edit', $master))
        ->assertInertia(fn (Assert $page) => $page
            ->where('clientCompany.uuid', $company->uuid)
            ->where('clientCompany.is_master', true)
            ->has('clientCompanies', 1));

    $this->actingAs($admin)->post(route('admin.client-companies.members.store', $company), [
        'name' => 'Sub User', 'email' => 'sub@example.com', 'role' => 'viewer',
    ])->assertSessionHasNoErrors();
    $sub = User::where('email', 'sub@example.com')->firstOrFail();
    expect($company->users()->whereKey($sub->id)->exists())->toBeTrue();

    $this->actingAs($admin)->delete(route('admin.client-companies.members.destroy', [$company, $sub]))
        ->assertSessionHasNoErrors();
    expect($company->users()->whereKey($sub->id)->exists())->toBeFalse();
});

test('only companies marked as client are offered for client users', function () {
    Notification::fake();
    $admin = User::factory()->create(['level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id]);
    $supplier = ContactCompany::create(['name' => 'Directory Supplier', 'is_client' => false, 'company_type' => 'internal']);
    $directory = ContactCompany::create([
        'name' => 'Directory Co',
        'is_client' => true,
        'company_type' => 'client',
        'client_portal_enabled' => true,
        'is_active' => true,
    ]);
    $client = portalLevel(UserLevel::CLIENT);

    $this->actingAs($admin)->get(route('admin.users.create'))
        ->assertInertia(fn (Assert $page) => $page->has('clientCompanies', 1)
            ->where('clientCompanies.0.name', 'Directory Co')
            ->where('clientCompanies.0.uuid', 'directory:'.$directory->uuid));

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Supplier Client', 'email' => 'supplier-client@example.com', 'level_id' => $client->id,
        'password' => 'Str0ng!Passw0rd#', 'password_confirmation' => 'Str0ng!Passw0rd#',
        'client_company_uuid' => 'directory:'.$supplier->uuid,
    ])->assertSessionHasErrors('client_company_uuid');

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Dir Client', 'email' => 'dir@example.com', 'level_id' => $client->id,
        'password' => 'Str0ng!Passw0rd#', 'password_confirmation' => 'Str0ng!Passw0rd#',
        'client_company_uuid' => 'directory:'.$directory->uuid,
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'dir@example.com')->firstOrFail();
    expect(ClientPortalAccess::company($user)->contact_company_id)->toBe($directory->id);

    $this->actingAs($admin)->get(route('admin.users.create'))
        ->assertInertia(fn (Assert $page) => $page->has('clientCompanies', 1)
            ->where('clientCompanies.0.uuid', ClientPortalAccess::company($user)->uuid));
});

test('the users list groups client company users under the company instead of separate rows', function () {
    $admin = User::factory()->create(['level_id' => portalLevel(UserLevel::SUPER_ADMIN)->id]);
    $company = portalCompany();
    $master = portalMember($company, 'master');
    $viewer = portalMember($company, 'viewer');
    $plain = User::factory()->create();

    $this->actingAs($admin)->get(route('admin.users.index'))
        ->assertInertia(function (Assert $page) use ($company, $master, $viewer, $plain) {
            $page->has('clientGroups', 1)
                ->where('clientGroups.0.uuid', $company->uuid)
                ->where('clientGroups.0.members.0.uuid', $master->uuid)
                ->where('clientGroups.0.members.0.client_role', 'master')
                ->has('clientGroups.0.members', 2);
            $ids = collect($page->toArray()['props']['users']['data'])->pluck('uuid');
            expect($ids)->toContain($plain->uuid)->not->toContain($master->uuid)->not->toContain($viewer->uuid);
        });

    expect($master->usesClientManagerMenu())->toBeTrue()
        ->and($viewer->usesClientManagerMenu())->toBeFalse()
        ->and($plain->usesClientManagerMenu())->toBeFalse();
});
