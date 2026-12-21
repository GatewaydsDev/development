<?php

use App\Models\Employee;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserCompanyMembership;
use App\Models\UserLevel;
use App\Support\AccessContext;
use App\Support\EmployeeAccount;
use App\Support\ProjectAccess;
use App\Support\UserLevelConsolidation;
use App\Support\UserMemberships;
use Illuminate\Validation\ValidationException;

function rbacSuperAdmin(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
    ]);
}

test('user levels are classified into internal client and system scopes', function () {
    $super = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $foreman = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    $client = UserLevel::firstOrCreate(['name' => UserLevel::CLIENT_PROJECT_MANAGER]);
    $child = UserLevel::query()->create([
        'name' => 'Sub-Client Viewer',
        'parent_id' => $client->id,
    ]);

    expect($super->fresh()->resolvedScope())->toBe(UserLevel::SCOPE_SYSTEM)
        ->and($foreman->fresh()->resolvedScope())->toBe(UserLevel::SCOPE_INTERNAL)
        ->and($client->fresh()->resolvedScope())->toBe(UserLevel::SCOPE_CLIENT)
        ->and($child->fresh()->resolvedScope())->toBe(UserLevel::SCOPE_CLIENT);
});

test('super administrator is consolidated onto super admin without dropping the old row', function () {
    $canonical = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $duplicate = UserLevel::query()->create(['name' => 'Super Administrator']);
    $user = User::factory()->create([
        'level_id' => $duplicate->id,
        'role' => 'super_administrator',
    ]);

    UserLevelConsolidation::run();

    expect($user->fresh()->level_id)->toBe($canonical->id)
        ->and($duplicate->fresh()->deprecated)->toBeTrue()
        ->and($duplicate->fresh()->name)->toBe('Super Administrator')
        ->and(UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->count())->toBe(1);
});

test('employee access rejects a client level and keeps the employee link', function () {
    $client = UserLevel::firstOrCreate(['name' => UserLevel::CLIENT]);
    $employee = Employee::query()->create([
        'first_name' => 'Luis',
        'last_name' => 'Mora',
        'email' => 'luis.mora@example.com',
        'job_title' => 'Foreman',
        'employment_status' => Employee::STATUS_ACTIVE,
    ]);

    expect(fn () => EmployeeAccount::sync($employee, $client, 'Welcome!@12'))
        ->toThrow(ValidationException::class);

    $foreman = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    $user = EmployeeAccount::sync($employee->fresh(), $foreman, 'Welcome!@12');

    expect($user)->not->toBeNull()
        ->and($user->employee_id)->toBe($employee->id)
        ->and($employee->fresh()->user_id)->toBe($user->id)
        ->and($user->level_id)->toBe($foreman->id);
});

test('a client company membership rejects an internal level', function () {
    $admin = rbacSuperAdmin();
    $foreman = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Pat Client',
            'email' => 'pat.client@example.com',
            'level_id' => $foreman->id,
            'client_company_name' => 'Northwind Doors',
            'password' => 'Welcome!@12ab',
            'password_confirmation' => 'Welcome!@12ab',
        ])
        ->assertSessionHasErrors('level_id');
});

test('a super admin keeps unrestricted access even after switching to foreman', function () {
    $admin = rbacSuperAdmin();
    $foreman = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    UserMemberships::syncAdditional($admin, [$foreman->id]);

    expect($admin->bypassesPermissionChecks())->toBeTrue()
        ->and(ProjectAccess::canCreate($admin))->toBeTrue();

    $membership = UserCompanyMembership::query()
        ->where('user_id', $admin->id)
        ->where('user_level_id', $foreman->id)
        ->firstOrFail();

    $this->actingAs($admin)
        ->post(route('access-context.update'), [
            'user_level_id' => $foreman->id,
            'company_id' => $membership->company_id,
            'client_company_id' => $membership->client_company_id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $admin = $admin->fresh();
    AccessContext::boot($admin, request());

    expect($admin->isSuperAdmin())->toBeTrue()
        ->and($admin->actingAsSuperAdmin())->toBeFalse()
        ->and($admin->bypassesPermissionChecks())->toBeTrue()
        ->and($admin->hasPermission('create-projects'))->toBeTrue()
        ->and(ProjectAccess::canCreate($admin))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.projects.create'))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('admin.user-levels.index'))
        ->assertOk();

    expect(UserActivity::query()->where('action', 'switch access context')->exists())->toBeTrue();
});

test('locked system levels cannot be deleted or moved off the system scope', function () {
    $admin = rbacSuperAdmin();
    $level = UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->firstOrFail();

    $this->actingAs($admin)
        ->delete(route('admin.user-levels.destroy', $level))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($level->fresh())->not->toBeNull();
});
