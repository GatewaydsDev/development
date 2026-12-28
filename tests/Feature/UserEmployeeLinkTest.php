<?php

use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\UserEmployeeLink;
use App\Support\UserLevelCatalog;

function linkAdmin(): User
{
    return User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
        'role' => 'super_admin',
    ]);
}

function staffEmployee(array $overrides = []): Employee
{
    return Employee::query()->create(array_merge([
        'first_name' => 'Ana',
        'last_name' => 'Ruiz',
        'email' => 'ana.ruiz@example.com',
        'job_title' => 'Foreman',
        'employment_status' => Employee::STATUS_ACTIVE,
    ], $overrides));
}

test('a user can be linked to an employee without changing the user level or a written job title', function () {
    $admin = linkAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create([
        'name' => 'Ricardo Scarpim',
        'email' => 'ricardo-link@example.com',
        'job_title' => 'Owner',
        'level_id' => $level->id,
        'role' => 'administrator',
    ]);
    $employee = staffEmployee();

    $this->actingAs($admin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'Ricardo Scarpim',
            'email' => 'ricardo-link@example.com',
            'job_title' => 'Owner',
            'level_id' => $level->id,
            'employee_uuid' => $employee->uuid,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user->refresh();
    $employee->refresh();

    expect($user->employee_id)->toBe($employee->id)
        ->and($user->job_title)->toBe('Owner')
        ->and($user->level_id)->toBe($level->id)
        ->and($employee->user_id)->toBe($user->id)
        ->and($user->employee?->job_title)->toBe('Foreman')
        ->and($employee->user?->id)->toBe($user->id);

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $admin->id,
        'action' => 'link employee',
        'subject_id' => $user->id,
    ]);
});

test('a super admin login is not linked to a company employee', function () {
    $admin = linkAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $user = User::factory()->create([
        'name' => 'System Super Admin',
        'email' => 'super-admin-link@example.com',
        'level_id' => $level->id,
        'role' => 'super_admin',
    ]);
    $employee = staffEmployee(['email' => 'super-admin-crew@example.com']);

    $this->actingAs($admin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'System Super Admin',
            'email' => 'super-admin-link@example.com',
            'level_id' => $level->id,
            'employee_uuid' => $employee->uuid,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->fresh()->employee_id)->toBeNull()
        ->and($user->fresh()->company_name)->toBe('Gateway Door Systems')
        ->and($user->fresh()->contact_company_id)->not->toBeNull()
        ->and($employee->fresh()->user_id)->toBeNull();
});

test('an employee already linked to another user is rejected', function () {
    $admin = linkAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $first = User::factory()->create([
        'email' => 'first-link@example.com',
        'level_id' => $level->id,
    ]);
    $second = User::factory()->create([
        'email' => 'second-link@example.com',
        'level_id' => $level->id,
    ]);
    $employee = staffEmployee(['email' => 'shared-crew@example.com']);

    UserEmployeeLink::sync($first, $employee);

    $this->actingAs($admin)
        ->patch(route('admin.users.update', $second), [
            'name' => $second->name,
            'email' => 'second-link@example.com',
            'level_id' => $level->id,
            'employee_uuid' => $employee->uuid,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertSessionHasErrors('employee_uuid');

    expect($second->fresh()->employee_id)->toBeNull()
        ->and($employee->fresh()->user_id)->toBe($first->id);
});

test('a linked employee can be cleared', function () {
    $admin = linkAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create([
        'email' => 'foreman-link@example.com',
        'level_id' => $level->id,
        'role' => 'administrator',
    ]);
    $employee = staffEmployee(['email' => 'foreman-crew@example.com']);
    UserEmployeeLink::sync($user, $employee);

    $this->actingAs($admin)
        ->patch(route('admin.users.update', $user), [
            'name' => $user->name,
            'email' => 'foreman-link@example.com',
            'level_id' => $level->id,
            'employee_uuid' => '',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->fresh()->employee_id)->toBeNull()
        ->and($employee->fresh()->user_id)->toBeNull();

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $admin->id,
        'action' => 'unlink employee',
        'subject_id' => $user->id,
    ]);
});

test('a user who is not an employee can stay unlinked', function () {
    $admin = linkAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Outside Contact',
            'email' => 'outside-contact@example.com',
            'job_title' => 'Consultant',
            'level_id' => $level->id,
            'employee_uuid' => '',
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'outside-contact@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->employee_id)->toBeNull()
        ->and($user->job_title)->toBe('Consultant')
        ->and($user->employee)->toBeNull();
});

test('the employee match command stays a dry run until apply is requested', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create([
        'name' => 'Pat Crew',
        'email' => 'pat.crew@example.com',
        'level_id' => $level->id,
    ]);
    $employee = staffEmployee([
        'first_name' => 'Pat',
        'last_name' => 'Crew',
        'email' => 'pat.crew@example.com',
        'job_title' => 'Installer',
    ]);
    $named = User::factory()->create([
        'name' => 'Name Only',
        'email' => 'name-only@example.com',
        'level_id' => $level->id,
    ]);
    $namedEmployee = staffEmployee([
        'first_name' => 'Name',
        'last_name' => 'Only',
        'email' => 'different-name@example.com',
        'job_title' => 'Helper',
    ]);

    $this->artisan('users:match-employees')
        ->expectsOutputToContain('Dry run only')
        ->assertSuccessful();

    expect($user->fresh()->employee_id)->toBeNull()
        ->and($employee->fresh()->user_id)->toBeNull();

    $this->artisan('users:match-employees', ['--apply' => true])
        ->assertSuccessful();

    expect($user->fresh()->employee_id)->toBe($employee->id)
        ->and($named->fresh()->employee_id)->toBeNull()
        ->and($namedEmployee->fresh()->user_id)->toBeNull();
});

test('an employee can be assigned to a company and a user can only link that company employee', function () {
    UserLevelCatalog::seed();
    $admin = linkAdmin();
    $level = UserLevel::query()->where('name', UserLevel::ADMINISTRATOR)->firstOrFail();
    $company = ContactCompany::query()->create([
        'name' => 'Field Crew Co',
        'company_type' => 'internal',
        'is_client' => false,
        'is_active' => true,
    ]);
    $other = ContactCompany::query()->create([
        'name' => 'Other Crew Co',
        'company_type' => 'internal',
        'is_client' => false,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.employees.store'), [
            'first_name' => 'Luis',
            'last_name' => 'Ortega',
            'email' => 'luis.company@example.com',
            'employment_status' => Employee::STATUS_ACTIVE,
            'contact_company_id' => $company->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.employees.index'));

    $employee = Employee::query()->where('email', 'luis.company@example.com')->firstOrFail();

    expect($employee->contact_company_id)->toBe($company->id);

    $this->actingAs($admin)
        ->post(route('admin.employees.store'), [
            'first_name' => 'No',
            'last_name' => 'Company',
            'email' => 'no.company@example.com',
            'employment_status' => Employee::STATUS_ACTIVE,
            'contact_company_id' => null,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.employees.index'));

    expect(Employee::query()->where('email', 'no.company@example.com')->firstOrFail()->contact_company_id)->toBeNull();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Luis Ortega',
            'email' => 'luis.login@example.com',
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'level_id' => $level->id,
            'user_scope' => 'system',
            'company_id' => $other->id,
            'employee_uuid' => $employee->uuid,
        ])
        ->assertSessionHasErrors('employee_uuid');
});
