<?php

use App\Models\MicrosoftAccount;
use App\Models\Profession;
use App\Models\User;
use App\Models\UserEmail;
use App\Models\UserLevel;
use App\Models\UserPhone;
use Illuminate\Support\Facades\DB;

test('a user can store many emails and phone numbers with one primary of each', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Melissa Sales',
            'email' => 'melissa.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'emails' => [
                ['email' => 'sales@gateway-ds.com', 'is_primary' => true],
                ['email' => 'melissa.desk@example.com', 'is_primary' => false],
            ],
            'phones' => [
                ['phone' => '(555) 010-1000', 'country' => 'US', 'is_primary' => false],
                ['phone' => '555-010-2000', 'country' => 'CA', 'is_primary' => true],
            ],
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'melissa.login@example.com')->firstOrFail();

    expect(UserEmail::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and($user->emails()->where('is_primary', true)->value('email'))->toBe('sales@gateway-ds.com')
        ->and($user->phones()->where('is_primary', true)->value('phone'))->toBe('555-010-2000')
        ->and($user->phones()->where('is_primary', true)->value('country'))->toBe('CA')
        ->and(UserPhone::query()->where('user_id', $user->id)->count())->toBe(2);

    $this->actingAs($superAdmin)
        ->get(route('admin.users.edit', $user))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('managedUser.emails.0.email', 'sales@gateway-ds.com')
            ->where('managedUser.emails.0.is_primary', true)
            ->where('managedUser.phones', fn ($phones) => collect($phones)->contains(
                fn ($phone) => $phone['phone'] === '555-010-2000' && $phone['is_primary'] === true,
            ))
        );

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'Melissa Sales',
            'email' => 'melissa.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => '',
            'password_confirmation' => '',
            'emails' => [
                ['email' => 'desk@example.com', 'is_primary' => true],
            ],
            'phones' => [
                ['phone' => '5550103000', 'is_primary' => true],
            ],
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->emails()->pluck('email')->all())->toBe(['desk@example.com'])
        ->and($user->phones()->pluck('phone')->all())->toBe(['5550103000']);
});

test('contact emails stay unique and a list keeps a single primary', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $other = userWithLevel(UserLevel::USER);

    $this->actingAs($superAdmin)
        ->from(route('admin.users.create'))
        ->post(route('admin.users.store'), [
            'name' => 'Duplicate Contact',
            'email' => 'fresh.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'emails' => [
                ['email' => $other->email, 'is_primary' => true],
            ],
            'phones' => [
                ['phone' => '555-010-1000', 'is_primary' => true],
                ['phone' => '(555) 010-1000', 'is_primary' => false],
            ],
        ])
        ->assertRedirect(route('admin.users.create'))
        ->assertSessionHasErrors(['emails.0.email', 'phones.1.phone']);

    expect(UserEmail::query()->count())->toBe(0);

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Primary Contact',
            'email' => 'primary.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'emails' => [
                ['email' => 'first@example.com', 'is_primary' => true],
                ['email' => 'second@example.com', 'is_primary' => true],
            ],
            'phones' => [],
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'primary.login@example.com')->firstOrFail();

    expect($user->emails()->where('is_primary', true)->count())->toBe(1)
        ->and($user->emails()->where('is_primary', true)->value('email'))->toBe('first@example.com');
});

test('only one contact email can be selected for two-step verification', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Two Step Contact',
            'email' => 'twostep.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'emails' => [
                ['email' => 'desk@example.com', 'is_primary' => true, 'is_two_factor' => true],
                ['email' => 'codes@example.com', 'is_primary' => false, 'is_two_factor' => true],
            ],
            'phones' => [],
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'twostep.login@example.com')->firstOrFail();

    expect($user->emails()->where('is_two_factor', true)->count())->toBe(1)
        ->and($user->emails()->where('is_two_factor', true)->value('email'))->toBe('desk@example.com');

    $this->actingAs($superAdmin)
        ->get(route('admin.users.edit', $user))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('managedUser.emails.0.email', 'desk@example.com')
            ->where('managedUser.emails.0.is_two_factor', true)
            ->where('managedUser.emails.1.email', 'codes@example.com')
            ->where('managedUser.emails.1.is_two_factor', false)
        );

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'Two Step Contact',
            'email' => 'twostep.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => '',
            'password_confirmation' => '',
            'emails' => [
                ['email' => 'desk@example.com', 'is_primary' => true, 'is_two_factor' => false],
                ['email' => 'codes@example.com', 'is_primary' => false, 'is_two_factor' => true],
            ],
            'phones' => [],
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->emails()->where('is_two_factor', true)->value('email'))->toBe('codes@example.com');
});

test('a super admin assigns a microsoft mailbox from user management', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $superAdmin->forceFill([
        'name' => 'Ricardo Scarpim',
        'email' => 'ricardo@gateway-ds.com',
    ])->save();
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canAssignMailbox', true)
            ->where('canCreateUserLevel', true));

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Ricardo',
            'email' => 'ricardo.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'microsoft_mailbox' => 'Ricardo@gateway-ds.com',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'ricardo.login@example.com')->firstOrFail();

    expect($user->microsoft_mailbox)->toBe('ricardo@gateway-ds.com')
        ->and($user->email)->toBe('ricardo.login@example.com');

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'Ricardo Updated',
            'email' => 'ricardo.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->fresh()->microsoft_mailbox)->toBe('ricardo@gateway-ds.com');

    $this->actingAs($superAdmin)
        ->from(route('admin.users.edit', $user))
        ->patch(route('admin.users.update', $user), [
            'name' => 'Ricardo Updated',
            'email' => 'ricardo.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => '',
            'password_confirmation' => '',
            'microsoft_mailbox' => '',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->fresh()->microsoft_mailbox)->toBeNull()
        ->and($user->fresh()->email)->toBe('ricardo.login@example.com');

    $user->forceFill(['microsoft_mailbox' => 'sales@gateway-ds.com'])->save();

    $this->actingAs($superAdmin)
        ->from(route('admin.users.create'))
        ->post(route('admin.users.store'), [
            'name' => 'Melissa',
            'email' => 'melissa.login@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'microsoft_mailbox' => 'sales@gateway-ds.com',
        ])
        ->assertRedirect(route('admin.users.create'))
        ->assertSessionHasErrors('microsoft_mailbox');

    expect(User::query()->where('email', 'melissa.login@example.com')->exists())->toBeFalse();
});

test('microsoft credentials are stored for a super administrator and kept off the page', function () {
    $superAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $superAdmin->forceFill([
        'name' => 'Ricardo Scarpim',
        'email' => 'ricardo@gateway-ds.com',
    ])->save();
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $secret = 'super-admin-secret-value';

    MicrosoftAccount::query()->where('username', 'ricardo@gateway-ds.com')->first()?->forceFill([
        'mailbox' => 'ricardo@gateway-ds.com',
        'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
        'client_secret' => $secret,
    ])->save();

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Ricardo',
            'email' => 'ricardo.admin@example.com',
            'level_id' => $superAdminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'ricardo.admin@example.com')->firstOrFail();
    $storedSecret = DB::table('users')->where('id', $user->id)->value('microsoft_client_secret');

    expect($user->microsoft_client_secret)->toBe($secret)
        ->and($user->microsoft_tenant_id)->toBe('aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa')
        ->and($user->microsoft_client_id)->toBe('bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb')
        ->and($user->microsoft_client_secret_id)->toBe('fa44d424-097c-4cd6-80f1-054ec9f5aefd')
        ->and($storedSecret)->not->toBe($secret)
        ->and(str_contains((string) $storedSecret, $secret))->toBeFalse();

    $edit = $this->actingAs($superAdmin)->get(route('admin.users.edit', $user));

    $edit->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('managedUser.microsoft_client_secret_saved', true)
            ->where('managedUser.microsoft_client_secret_id', 'fa44d424-097c-4cd6-80f1-054ec9f5aefd')
            ->missing('managedUser.microsoft_client_secret'));

    expect($edit->getContent())->not->toContain($secret);

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'Ricardo',
            'email' => 'ricardo.admin@example.com',
            'level_id' => $superAdminLevel->id,
            'password' => '',
            'password_confirmation' => '',
            'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    expect($user->fresh()->microsoft_client_secret)->toBe($secret);

    $this->actingAs($superAdmin)
        ->from(route('admin.users.create'))
        ->post(route('admin.users.store'), [
            'name' => 'Office Admin',
            'email' => 'office.admin@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
            'microsoft_client_secret' => $secret,
            'microsoft_client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $office = User::query()->where('email', 'office.admin@example.com')->firstOrFail();

    expect($office->microsoft_client_secret)->toBeNull()
        ->and($office->microsoft_client_secret_id)->toBeNull();
});

test('only ricardo scarpim can see his account, while every super admin can manage microsoft 365', function () {
    $ricardo = userWithLevel(UserLevel::SUPER_ADMIN);
    $ricardo->forceFill([
        'name' => 'Ricardo Scarpim',
        'email' => 'ricardo@gateway-ds.com',
        'job_title' => 'Owner',
    ])->save();

    $other = userWithLevel(UserLevel::SUPER_ADMIN);
    $level = UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->firstOrFail();
    Profession::create(['name' => 'Estimator']);

    $this->actingAs($other)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canManageMicrosoft', true)
            ->where('users.data', fn ($users) => collect($users)->pluck('email')->doesntContain('ricardo@gateway-ds.com')));

    $this->actingAs($other)
        ->get(route('admin.users.index', ['search' => 'ricardo@gateway-ds.com']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.data', fn ($users) => collect($users)->pluck('email')->doesntContain('ricardo@gateway-ds.com')));

    $this->actingAs($other)
        ->get(route('admin.users.edit', $ricardo))
        ->assertNotFound();

    $this->actingAs($other)
        ->patch(route('admin.users.update', $ricardo), [
            'name' => 'Ricardo Scarpim',
            'email' => 'ricardo@gateway-ds.com',
            'level_id' => $level->id,
            'microsoft_mailbox' => 'other@gateway-ds.com',
            'job_title' => 'Changed',
        ])
        ->assertNotFound();

    expect($ricardo->fresh()->microsoft_mailbox)->toBeNull()
        ->and($ricardo->fresh()->job_title)->toBe('Owner');

    $this->actingAs($other)
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canAssignMailbox', true)
            ->where('positions', fn ($positions) => collect($positions)->pluck('name')->contains('Estimator')));

    $target = userWithLevel(UserLevel::ADMIN);

    $this->actingAs($other)
        ->patch(route('admin.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'level_id' => $target->level_id,
            'microsoft_mailbox' => 'sneak@gateway-ds.com',
        ])
        ->assertRedirect();

    expect($target->fresh()->microsoft_mailbox)->toBe('sneak@gateway-ds.com');

    $this->actingAs($ricardo)
        ->get(route('admin.users.edit', $ricardo))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canAssignMailbox', true)
            ->where('managedUser.job_title', 'Owner')
            ->where('positions', fn ($positions) => collect($positions)->pluck('name')->contains('Owner')));

    $this->actingAs($ricardo)
        ->patch(route('admin.users.update', $other), [
            'name' => $other->name,
            'email' => $other->email,
            'level_id' => $level->id,
            'job_title' => 'Project Manager',
        ])
        ->assertRedirect();

    expect($other->fresh()->job_title)->toBe('Project Manager')
        ->and(Profession::query()->where('name', 'Project Manager')->exists())->toBeTrue();
});
