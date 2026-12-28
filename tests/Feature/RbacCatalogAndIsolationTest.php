<?php

use App\Models\ClientCompany;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\AccessContext;
use App\Support\AccessPermissionCache;
use App\Support\ClientPortalAccess;
use App\Support\GateKeyReport;
use App\Support\ProjectAccess;
use App\Support\UserLevelAccess;
use App\Support\UserLevelCatalog;
use App\Support\UserMemberships;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function catalogAdmin(): User
{
    return User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
        'role' => 'super_admin',
    ]);
}

test('the catalog seeds scoped internal and client levels and keeps one system super admin', function () {
    UserLevelCatalog::seed();

    expect(UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->value('scope'))->toBe(UserLevel::SCOPE_SYSTEM)
        ->and(UserLevel::query()->where('name', UserLevel::ADMINISTRATOR)->value('scope'))->toBe(UserLevel::SCOPE_SYSTEM)
        ->and(UserLevel::query()->where('name', UserLevel::SALES_MANAGER)->value('scope'))->toBe(UserLevel::SCOPE_SYSTEM)
        ->and(UserLevel::query()->where('name', UserLevel::SALES_ACCOUNT_MANAGER)->value('scope'))->toBe(UserLevel::SCOPE_SYSTEM)
        ->and(UserLevel::query()->where('name', UserLevel::PROJECT_MANAGER)->value('scope'))->toBe(UserLevel::SCOPE_INTERNAL)
        ->and(UserLevel::query()->where('name', UserLevel::FOREMAN)->value('scope'))->toBe(UserLevel::SCOPE_INTERNAL)
        ->and(UserLevel::query()->where('name', UserLevel::JOURNEY_EMPLOYEE)->value('scope'))->toBe(UserLevel::SCOPE_INTERNAL)
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT)->value('scope'))->toBe(UserLevel::SCOPE_CLIENT)
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->value('parent_id'))->toBe(UserLevel::query()->where('name', UserLevel::CLIENT)->value('id'))
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT_COORDINATOR)->value('parent_id'))->toBe(UserLevel::query()->where('name', UserLevel::CLIENT)->value('id'))
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT_ADMIN)->value('parent_id'))->toBe(UserLevel::query()->where('name', UserLevel::CLIENT)->value('id'))
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT_VIEWER)->value('scope'))->toBe(UserLevel::SCOPE_CLIENT)
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT_COORDINATOR)->value('scope'))->toBe(UserLevel::SCOPE_CLIENT)
        ->and(UserLevel::query()->where('name', UserLevel::CLIENT_ADMIN)->value('scope'))->toBe(UserLevel::SCOPE_CLIENT)
        ->and(UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->where('is_active', true)->count())->toBe(1);
});

test('add user create ignores a posted employee link and stays unlinked', function () {
    $admin = catalogAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::EMPLOYEE]);
    $employee = Employee::query()->create([
        'first_name' => 'Ana',
        'last_name' => 'Ruiz',
        'email' => 'ana.ruiz@example.com',
        'job_title' => 'Foreman',
        'employment_status' => Employee::STATUS_ACTIVE,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Create')
            ->has('employees'));

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'New Hire',
            'email' => 'new-hire@example.com',
            'job_title' => 'Installer',
            'level_id' => $level->id,
            'employee_uuid' => $employee->uuid,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'new-hire@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->employee_id)->toBeNull()
        ->and($user->job_title)->toBe('Installer')
        ->and($employee->fresh()->user_id)->toBeNull();
});

test('a client user only sees projects for the assigned company', function () {
    $alpha = ClientCompany::create(['name' => 'Alpha Doors']);
    $beta = ClientCompany::create(['name' => 'Beta Doors']);
    $alphaProject = Project::create(['name' => 'Alpha Tower']);
    $alphaProject->forceFill(['client_company_id' => $alpha->id])->save();
    $betaProject = Project::create(['name' => 'Beta Tower']);
    $betaProject->forceFill(['client_company_id' => $beta->id])->save();

    $level = UserLevel::firstOrCreate(['name' => UserLevel::CLIENT_VIEWER]);
    $level->forceFill(['permissions' => $level->defaultPermissions(), 'scope' => UserLevel::SCOPE_CLIENT])->save();

    $user = User::factory()->create(['level_id' => $level->id]);
    $alpha->users()->attach($user->id, ['is_master' => false, 'all_projects' => true]);

    expect(ClientPortalAccess::canViewProject($user, $alphaProject))->toBeTrue()
        ->and(ClientPortalAccess::canViewProject($user, $betaProject))->toBeFalse()
        ->and(ProjectAccess::canOpen($user, $betaProject))->toBeFalse();

    $visible = Project::query();
    ProjectAccess::limitToAccessible($visible, $user);

    expect($visible->pluck('id')->all())->toBe([$alphaProject->id]);
});

test('client levels cannot keep internal admin gates', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::CLIENT_APPROVER]);
    $level->forceFill(['scope' => UserLevel::SCOPE_CLIENT])->save();

    $normalized = UserLevelAccess::normalize([
        'manage-expenses' => true,
        'view-user-activity' => true,
        'view-system-updates' => true,
        'manage-osha-sections' => true,
        'view-document-scanner' => true,
        'view-takeoffs' => true,
        'view-client-portal' => true,
    ], $level);

    expect($normalized['manage-expenses'])->toBeFalse()
        ->and($normalized['view-user-activity'])->toBeFalse()
        ->and($normalized['view-system-updates'])->toBeFalse()
        ->and($normalized['manage-osha-sections'])->toBeFalse()
        ->and($normalized['view-document-scanner'])->toBeFalse()
        ->and($normalized['view-takeoffs'])->toBeFalse()
        ->and($normalized['view-client-portal'])->toBeTrue()
        ->and($level->fresh()->hasPermission('manage-expenses'))->toBeFalse();
});

test('super admin gates stay locked and the gate key report keeps current names', function () {
    $admin = catalogAdmin();
    $level = UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->firstOrFail();

    expect(fn () => UserLevelAccess::update($level, ['manage-expenses' => false]))
        ->toThrow(ValidationException::class);

    $report = GateKeyReport::diff();

    expect($report['removed'])->toBe([])
        ->and($report['renamed']['Super Administrator'])->toBe('Super Admin')
        ->and(Gate::has('manage-expenses'))->toBeTrue()
        ->and($admin->actingAsSuperAdmin())->toBeTrue();
});

test('permission cache keys follow the active company and level', function () {
    $admin = catalogAdmin();
    $foreman = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    UserMemberships::syncAdditional($admin, [$foreman->id]);

    $before = AccessPermissionCache::key($admin);

    expect($admin->hasPermission('create-projects'))->toBeTrue();

    $membership = $admin->memberships()->where('user_level_id', $foreman->id)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('access-context.update'), [
            'user_level_id' => $foreman->id,
            'company_id' => $membership->company_id,
            'client_company_id' => $membership->client_company_id,
        ])
        ->assertRedirect();

    $admin = $admin->fresh();
    AccessContext::boot($admin, request());

    expect(AccessPermissionCache::key($admin))->not->toBe($before)
        ->and($admin->hasPermission('create-projects'))->toBeTrue()
        ->and($admin->bypassesPermissionChecks())->toBeTrue()
        ->and($admin->actingAsSuperAdmin())->toBeFalse();
});
