<?php

use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\User;
use App\Models\UserEmail;
use App\Models\UserLevel;
use App\Models\UserPhone;
use Inertia\Testing\AssertableInertia as Assert;

function userWithLevel(string $levelName): User
{
    $level = UserLevel::firstOrCreate(['name' => $levelName]);

    return User::factory()->create(['level_id' => $level->id]);
}

test('super admins can view the users list', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);

    User::factory()->create([
        'name' => 'Gateway Manager',
        'email' => 'manager@example.com',
    ]);

    $this->actingAs($superAdmin)
        ->get(route('admin.users.index', ['search' => 'manager@example.com']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Index')
            ->where('users.data.0.email', 'manager@example.com')
        );
});

test('users without management access cannot view the users list', function () {
    $user = userWithLevel(UserLevel::USER);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('super admins can create users', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'New Gateway Admin',
            'email' => 'new-admin@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $this->assertDatabaseHas('users', [
        'email' => 'new-admin@example.com',
        'level_id' => $adminLevel->id,
        'role' => 'admin',
    ]);
});

test('super admins can update users', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $managedUser = userWithLevel(UserLevel::USER);
    $projectManagerLevel = UserLevel::firstOrCreate([
        'name' => UserLevel::PROJECT_MANAGER,
    ]);

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.update', $managedUser), [
            'name' => 'Updated Manager',
            'email' => 'updated-manager@example.com',
            'level_id' => $projectManagerLevel->id,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $this->assertDatabaseHas('users', [
        'id' => $managedUser->id,
        'email' => 'updated-manager@example.com',
        'level_id' => $projectManagerLevel->id,
        'role' => 'project_manager',
    ]);
});

test('super administrator level name can view the users list', function () {
    $level = UserLevel::firstOrCreate(['name' => 'Super Administrator']);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'administrator',
    ]);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertOk();
});

test('super_admin role can view the users list', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
    ]);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertOk();
});

test('granted user permissions open the user pages and denied permissions keep them closed', function () {
    $level = UserLevel::firstOrCreate(['name' => 'List Only']);
    $level->forceFill([
        'permissions' => [
            'view-dashboard' => true,
            'manage-profile' => true,
            'view-users' => true,
            'create-users' => true,
            'update-users' => true,
            'manage-access' => false,
        ],
    ])->save();

    $user = User::factory()->create(['level_id' => $level->id]);
    $managedUser = userWithLevel(UserLevel::USER);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('admin.users.create'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('admin.users.edit', $managedUser))
        ->assertOk();

    $level->forceFill([
        'permissions' => [
            'view-dashboard' => true,
            'manage-profile' => true,
            'view-users' => false,
            'create-users' => false,
            'update-users' => false,
        ],
    ])->save();
    $user->unsetRelation('level');

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('a super admin can save a user through the spoofed form post', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $target = userWithLevel(UserLevel::ADMIN);

    $this->actingAs($superAdmin)->post(route('admin.users.update', $target), [
        '_method' => 'PATCH',
        'name' => 'New Name',
        'email' => $target->email,
        'level_id' => $target->level_id,
    ])->assertRedirect(route('admin.users.index', absolute: false));

    expect($target->fresh()->name)->toBe('New Name');
});

test('a super admin archives a user and the archive cascades', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $target = userWithLevel(UserLevel::ADMIN);
    $target->emails()->create(['email' => 'extra@example.com', 'is_primary' => true]);
    $target->phones()->create(['phone' => '555-010-2000', 'country' => 'US', 'is_primary' => true]);

    $this->actingAs($superAdmin)
        ->delete(route('admin.users.destroy', $target))
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect(User::find($target->id))->toBeNull()
        ->and(User::withTrashed()->find($target->id))->not->toBeNull()
        ->and(UserEmail::where('user_id', $target->id)->count())->toBe(0)
        ->and(UserEmail::withTrashed()->where('user_id', $target->id)->count())->toBe(1)
        ->and(UserPhone::where('user_id', $target->id)->count())->toBe(0);

    User::withTrashed()->find($target->id)->restore();

    expect(UserEmail::where('user_id', $target->id)->count())->toBe(1);
});

test('only super admins can archive and never themselves or other super admins', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $otherSuper = userWithLevel(UserLevel::SUPER_ADMIN);
    $admin = userWithLevel(UserLevel::ADMIN);
    $target = userWithLevel(UserLevel::ADMIN);

    $this->actingAs($superAdmin)->delete(route('admin.users.destroy', $superAdmin))->assertForbidden();
    $this->actingAs($superAdmin)->delete(route('admin.users.destroy', $otherSuper))->assertForbidden();
    $this->actingAs($admin)->delete(route('admin.users.destroy', $target))->assertStatus(403);

    expect(User::find($target->id))->not->toBeNull();
});

test('a super admin can list and restore archived users', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $target = userWithLevel(UserLevel::ADMIN);
    $target->delete();

    $this->actingAs($superAdmin)->get(route('admin.users.index', ['archived' => 1]))
        ->assertInertia(fn ($page) => $page->where('users.data.0.id', $target->id)->where('users.data.0.archived', true));

    $this->actingAs($superAdmin)->patch(route('admin.users.restore', $target->uuid))->assertRedirect();

    expect(User::find($target->id))->not->toBeNull();
});

test('a user sharing the owner name is editable by the owner account', function () {
    $owner = User::factory()->create(['email' => User::PRIVATE_ACCOUNT_EMAIL, 'name' => 'Ricardo Scarpim']);
    $owner->update(['level_id' => userWithLevel(UserLevel::SUPER_ADMIN)->level_id]);
    $other = User::factory()->create(['email' => 'rscarpim1973@gmail.com', 'name' => 'Ricardo Scarpim', 'level_id' => $owner->level_id]);

    $this->actingAs($owner)->get(route('admin.users.edit', $other))->assertOk();
});

test('an existing company is stored by id and an unknown name stays as text', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $company = ContactCompany::query()->create(['name' => 'Harbor Doors']);
    $directoryCount = ContactCompany::query()->count();
    $profileCount = Company::query()->count();

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Linked Person',
            'email' => 'linked-person@example.com',
            'company_id' => $company->id,
            'company_name' => 'Harbor Doors',
            'level_id' => $level->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ])
        ->assertRedirect();

    $linked = User::query()->where('email', 'linked-person@example.com')->first();
    expect($linked?->contact_company_id)->toBe($company->id)
        ->and($linked?->company_name)->toBe('Harbor Doors');

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Outside Person',
            'email' => 'outside-person@example.com',
            'company_id' => '',
            'company_name' => 'Not In The System',
            'level_id' => $level->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ])
        ->assertRedirect();

    $outside = User::query()->where('email', 'outside-person@example.com')->first();
    expect($outside?->contact_company_id)->toBeNull()
        ->and($outside?->company_name)->toBe('Not In The System')
        ->and(ContactCompany::query()->count())->toBe($directoryCount)
        ->and(Company::query()->count())->toBe($profileCount)
        ->and(ContactCompany::query()->where('name', 'Not In The System')->exists())->toBeFalse();

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.update', $linked), [
            'name' => 'Linked Person',
            'email' => 'linked-person@example.com',
            'company_id' => '',
            'company_name' => 'harbor doors',
            'level_id' => $level->id,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect();

    expect($linked->fresh())
        ->contact_company_id->toBe($company->id)
        ->company_name->toBe('Harbor Doors');
});

test('a super sales manager can view users but cannot administer them', function () {
    $level = UserLevel::query()->firstOrCreate(['name' => UserLevel::SUPER_SALES_MANAGER]);
    $level->forceFill([
        'permissions' => array_merge($level->defaultPermissions(), [
            'manage-access' => true,
            'view-user-activity' => true,
            'create-users' => true,
            'update-users' => true,
            'archive-users' => true,
        ]),
    ])->save();
    $manager = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_sales_manager',
        'permission_overrides' => [
            'manage-access' => true,
            'create-users' => true,
            'update-users' => true,
        ],
    ]);
    $target = userWithLevel(UserLevel::USER);

    $this->actingAs($manager)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($manager)->get(route('admin.users.create'))->assertForbidden();
    $this->actingAs($manager)->get(route('admin.users.edit', $target))->assertForbidden();
    $this->actingAs($manager)->delete(route('admin.users.destroy', $target))->assertForbidden();
    $this->actingAs($manager)->get(route('admin.access-control.index'))->assertForbidden();
    $this->actingAs($manager)->get(route('admin.user-activities.index'))->assertForbidden();
});
