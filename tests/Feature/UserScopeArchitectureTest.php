<?php

use App\Models\ClientCompany;
use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\ClientPortalAccess;
use App\Support\ProjectAccess;
use App\Support\UserLevelCatalog;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

test('the catalog maps legacy levels onto the three scopes', function () {
    UserLevel::query()->create(['name' => UserLevel::OFFICE_ADMINISTRATOR, 'scope' => UserLevel::SCOPE_INTERNAL]);
    UserLevel::query()->create(['name' => UserLevel::EMPLOYEE, 'scope' => UserLevel::SCOPE_INTERNAL]);
    UserLevel::query()->create(['name' => UserLevel::CLIENT_APPROVER_LEGACY, 'scope' => UserLevel::SCOPE_CLIENT]);

    $officeUser = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::OFFICE_ADMINISTRATOR)->value('id'),
    ]);
    $employeeUser = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::EMPLOYEE)->value('id'),
    ]);
    $clientUser = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::CLIENT_APPROVER_LEGACY)->value('id'),
    ]);

    UserLevelCatalog::seed();

    expect($officeUser->fresh()->level?->name)->toBe(UserLevel::ADMINISTRATOR)
        ->and($employeeUser->fresh()->level?->name)->toBe(UserLevel::JOURNEY_EMPLOYEE)
        ->and($clientUser->fresh()->level?->name)->toBe(UserLevel::CLIENT_ADMIN)
        ->and(UserLevel::query()->where('name', UserLevel::OFFICE_ADMINISTRATOR)->value('deprecated'))->toBeTrue()
        ->and(Schema::hasColumn('companies', 'company_type'))->toBeTrue()
        ->and(Schema::hasColumn('client_companies', 'portal_enabled'))->toBeTrue();
});

test('a client user stays inside the assigned company portal', function () {
    UserLevelCatalog::seed();
    $company = ClientCompany::create(['name' => 'Harbor Client', 'company_type' => 'client', 'portal_enabled' => true]);
    $other = ClientCompany::create(['name' => 'Other Client', 'company_type' => 'client', 'portal_enabled' => true]);
    $project = Project::create(['name' => 'Harbor Job']);
    $project->forceFill(['client_company_id' => $company->id])->save();
    $foreign = Project::create(['name' => 'Other Job']);
    $foreign->forceFill(['client_company_id' => $other->id])->save();

    $viewerLevel = UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->firstOrFail();
    $viewerLevel->forceFill([
        'permissions' => [
            ...$viewerLevel->defaultPermissions(),
            'view-project-photos' => false,
            'view-project-videos' => false,
        ],
        'mobile_permissions' => [
            ...$viewerLevel->defaultPermissions(),
            'view-project-photos' => false,
            'view-project-videos' => false,
        ],
    ])->save();
    $viewer = User::factory()->create([
        'level_id' => $viewerLevel->id,
    ]);
    $company->users()->attach($viewer->id, [
        'is_master' => false,
        'all_projects' => true,
        'can_view_progress' => true,
        'can_view_photos' => true,
        'can_view_videos' => true,
    ]);

    expect(ClientPortalAccess::canViewProject($viewer, $project))->toBeTrue()
        ->and(ClientPortalAccess::canViewProject($viewer, $foreign))->toBeFalse()
        ->and(ClientPortalAccess::canViewPhotos($viewer->fresh()))->toBeFalse()
        ->and(ClientPortalAccess::canViewVideos($viewer->fresh()))->toBeFalse();

    $this->actingAs($viewer)->get(route('portal.projects.show', $foreign))->assertNotFound();
    $this->actingAs($viewer)->get(route('admin.projects.index'))->assertForbidden();
});

test('add user create offers the three scopes and parent company', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    Company::query()->create(['name' => 'Gateway Parent', 'company_type' => Company::TYPE_PARENT, 'is_active' => true]);

    $this->actingAs($admin)
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Create')
            ->where('parentCompany.company_type', 'parent')
            ->has('clientCompanies')
            ->where('levels', function ($levels): bool {
                $names = collect($levels)->pluck('name');

                return $names->contains(UserLevel::ADMINISTRATOR)
                    && $names->contains(UserLevel::JOURNEY_EMPLOYEE)
                    && $names->contains(UserLevel::CLIENT_ADMIN)
                    && $names->contains(UserLevel::CLIENT_COORDINATOR)
                    && $names->contains(UserLevel::CLIENT_VIEWER)
                    && collect($levels)->contains(fn ($level): bool => ($level['name'] ?? null) === UserLevel::CLIENT_VIEWER
                        && ($level['permissions']['view-assigned-projects'] ?? false) === true
                        && ($level['permissions']['view-project-photos'] ?? false) === true
                        && ($level['permissions']['view-client-job-progress'] ?? false) === true)
                    && collect($levels)->contains(fn ($level): bool => ($level['name'] ?? null) === UserLevel::SUPER_ADMIN
                        && ($level['description'] ?? null) === 'Super administrator of the system. Full access to every company, user, and setting.')
                    && collect($levels)->contains(fn ($level): bool => ($level['name'] ?? null) === UserLevel::CLIENT_VIEWER
                        && filled($level['description'] ?? null));
            }));
});

test('a super admin can add a preferred language while creating a user', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.users.create'))
        ->post(route('admin.languages.store'), ['name' => 'Portuguese'])
        ->assertRedirect(route('admin.users.create'));

    $this->assertDatabaseHas('languages', ['name' => 'Portuguese']);
});

test('a field user can be created without a company and a client cannot take a system level', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $foreman = UserLevel::query()->where('name', UserLevel::FOREMAN)->firstOrFail();
    $clientAdmin = UserLevel::query()->where('name', UserLevel::CLIENT_ADMIN)->firstOrFail();
    $administrator = UserLevel::query()->where('name', UserLevel::ADMINISTRATOR)->firstOrFail();

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Field Lead',
        'email' => 'field.lead@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $foreman->id,
        'user_scope' => 'internal',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $created = User::query()->where('email', 'field.lead@example.com')->firstOrFail();

    expect($created->contact_company_id)->toBeNull()
        ->and($created->employee_id)->toBeNull();

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Client Lead',
        'email' => 'client.lead@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $clientAdmin->id,
        'user_scope' => 'client',
        'additional_level_ids' => [$administrator->id],
        'client_company_name' => 'Harbor Client',
    ])->assertSessionHasErrors('additional_level_ids');
});

test('a client company with portal access turned off cannot open the portal', function () {
    UserLevelCatalog::seed();
    $company = ClientCompany::create(['name' => 'Closed Client', 'company_type' => 'client', 'portal_enabled' => false]);
    $project = Project::create(['name' => 'Closed Job']);
    $project->forceFill(['client_company_id' => $company->id])->save();
    $viewer = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->value('id'),
    ]);
    $company->users()->attach($viewer->id, [
        'is_master' => false,
        'all_projects' => true,
        'can_view_progress' => true,
        'can_view_photos' => true,
        'can_view_videos' => true,
    ]);

    expect(ClientPortalAccess::canOpen($viewer))->toBeFalse();
    $this->actingAs($viewer)->get(route('portal.index'))->assertForbidden();
});

test('super admin bypasses permission checks and project scoping', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $company = ClientCompany::create(['name' => 'Scoped Client', 'company_type' => 'client', 'portal_enabled' => true]);
    $project = Project::create(['name' => 'Scoped Job']);
    $project->forceFill(['client_company_id' => $company->id])->save();

    expect($admin->bypassesPermissionChecks())->toBeTrue()
        ->and($admin->hasPermission('create-projects'))->toBeTrue()
        ->and(ProjectAccess::canOpen($admin, $project))->toBeTrue();

    $this->actingAs($admin)->get(route('admin.projects.index'))->assertOk();
    $this->actingAs($admin)->get(route('admin.access-control.edit'))->assertOk();
});

test('add user create lists employees with their company', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $company = ContactCompany::query()->create([
        'name' => 'Field Company',
        'company_type' => 'internal',
        'is_client' => false,
        'is_active' => true,
    ]);
    Employee::query()->create([
        'first_name' => 'Luis',
        'last_name' => 'Ortega',
        'email' => 'luis.ortega@example.com',
        'employment_status' => 'active',
        'contact_company_id' => $company->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('employees')
            ->where('employees.0.contact_company_id', $company->id));
});

test('only a super admin or administrator can add a client user and override permissions', function () {
    UserLevelCatalog::seed();
    $administrator = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::ADMINISTRATOR)->value('id'),
        'role' => 'administrator',
    ]);
    $manager = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::PROJECT_MANAGER)->value('id'),
        'role' => 'project_manager',
    ]);
    $manager->level?->forceFill([
        'permissions' => [
            ...($manager->level->permissions ?? []),
            'create-users' => true,
            'update-users' => true,
            'view-users' => true,
        ],
    ])->save();
    $viewer = UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->firstOrFail();
    $company = ClientCompany::create(['name' => 'Admin Client Co', 'company_type' => 'client', 'portal_enabled' => true]);

    $this->actingAs($manager)->post(route('admin.users.store'), [
        'name' => 'Blocked Client',
        'email' => 'blocked.client@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $viewer->id,
        'user_scope' => 'client',
        'client_company_uuid' => $company->uuid,
    ])->assertForbidden();

    $this->actingAs($administrator)->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManageClientUsers', true)
            ->where('canManageIndividualPermissions', true));

    $this->actingAs($administrator)->post(route('admin.users.store'), [
        'name' => 'Admin Client',
        'email' => 'admin.client@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $viewer->id,
        'user_scope' => 'client',
        'client_company_uuid' => $company->uuid,
        'permission_overrides' => [
            'view-project-photos' => false,
        ],
        'mobile_permission_overrides' => [
            'view-project-photos' => false,
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $created = User::query()->where('email', 'admin.client@example.com')->firstOrFail();

    expect($created->hasPermission('view-project-photos'))->toBeFalse()
        ->and($created->permission_overrides['view-project-photos'] ?? null)->toBeFalse();
});

test('a client user with a linked company can be opened and updated', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $viewer = UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->firstOrFail();
    $directory = ContactCompany::create([
        'name' => 'Harbor Edit Client',
        'company_type' => 'client',
        'is_client' => true,
        'client_portal_enabled' => true,
        'is_active' => true,
    ]);
    $company = ClientCompany::create([
        'name' => 'Harbor Edit Client',
        'contact_company_id' => $directory->id,
        'company_type' => 'client',
        'portal_enabled' => true,
    ]);
    $client = User::factory()->create([
        'name' => 'Harbor Client User',
        'email' => 'harbor.client.edit@example.com',
        'level_id' => $viewer->id,
        'role' => 'client_viewer',
        'contact_company_id' => $directory->id,
        'company_name' => $directory->name,
    ]);
    $company->users()->attach($client->id, ['is_master' => false, 'all_projects' => true]);

    $this->actingAs($admin)->get(route('admin.users.edit', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Edit')
            ->where('managedUser.company_id', $directory->id)
            ->has('companies'));

    $this->actingAs($admin)->patch(route('admin.users.update', $client), [
        'name' => 'Harbor Client Updated',
        'email' => 'harbor.client.edit@example.com',
        'level_id' => $viewer->id,
        'user_scope' => 'client',
        'client_company_uuid' => $company->uuid,
        'company_id' => $directory->id,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($client->fresh()->name)->toBe('Harbor Client Updated');
});

test('a client user can override inherited portal permissions', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $viewer = UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->firstOrFail();

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Harbor Viewer',
        'email' => 'harbor.viewer@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $viewer->id,
        'user_scope' => 'client',
        'client_company_name' => 'Harbor Override Client',
        'permission_overrides' => [
            'view-project-photos' => false,
        ],
        'mobile_permission_overrides' => [
            'view-project-photos' => false,
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $created = User::query()->where('email', 'harbor.viewer@example.com')->firstOrFail();

    expect($created->hasPermission('view-assigned-projects'))->toBeTrue()
        ->and($created->hasPermission('view-project-photos'))->toBeFalse()
        ->and($created->permission_overrides['view-project-photos'] ?? null)->toBeFalse();
});

test('a field user login ignores additional user levels', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $foreman = UserLevel::query()->where('name', UserLevel::FOREMAN)->firstOrFail();
    $administrator = UserLevel::query()->where('name', UserLevel::ADMINISTRATOR)->firstOrFail();
    $company = ContactCompany::query()->create([
        'name' => 'Field Crew Co',
        'company_type' => 'internal',
        'is_client' => false,
        'is_active' => true,
    ]);

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Field Foreman',
        'email' => 'field.foreman@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $foreman->id,
        'user_scope' => 'internal',
        'company_id' => $company->id,
        'additional_level_ids' => [$administrator->id],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $created = User::query()->where('email', 'field.foreman@example.com')->firstOrFail();

    expect($created->memberships()->where('user_level_id', $administrator->id)->exists())->toBeFalse()
        ->and($created->contact_company_id)->toBeNull()
        ->and($created->employee_id)->toBeNull();
});

test('a super admin login ignores additional user levels', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $superAdmin = UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->firstOrFail();
    $foreman = UserLevel::query()->where('name', UserLevel::FOREMAN)->firstOrFail();

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'System Super Admin',
        'email' => 'system.super.admin@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $superAdmin->id,
        'user_scope' => 'system',
        'additional_level_ids' => [$foreman->id],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $created = User::query()->where('email', 'system.super.admin@example.com')->firstOrFail();

    $parent = ContactCompany::query()->where('name', 'Gateway Door Systems')->first();

    expect($created->memberships()->where('user_level_id', $foreman->id)->exists())->toBeFalse()
        ->and($created->company_name)->toBe('Gateway Door Systems')
        ->and($created->contact_company_id)->toBe($parent?->id)
        ->and($created->employee_id)->toBeNull();

    $this->actingAs($admin)->patch(route('admin.users.update', $created), [
        'name' => 'System Super Admin',
        'email' => 'system.super.admin@example.com',
        'level_id' => $superAdmin->id,
        'user_scope' => 'system',
        'company_name' => 'Other Company',
        'password' => '',
        'password_confirmation' => '',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($created->fresh()->company_name)->toBe('Gateway Door Systems')
        ->and($created->fresh()->contact_company_id)->toBe($parent?->id);

    $this->actingAs($admin)
        ->get(route('admin.users.edit', $created))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Edit')
            ->where('managedUser.company_name', 'Gateway Door Systems')
            ->where('managedUser.company_id', $parent?->id));
});

test('client portal rejects a non-client level on a client company', function () {
    UserLevelCatalog::seed();
    $admin = User::factory()->create([
        'level_id' => UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('id'),
        'role' => 'super_admin',
        'is_master' => true,
    ]);
    $foreman = UserLevel::query()->where('name', UserLevel::FOREMAN)->firstOrFail();

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Wrong Client Level',
        'email' => 'wrong.client.level@example.com',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
        'level_id' => $foreman->id,
        'user_scope' => 'client',
        'client_company_name' => 'Harbor Client',
    ])->assertSessionHasErrors('level_id');
});
