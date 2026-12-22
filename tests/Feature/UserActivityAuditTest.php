<?php

use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use Inertia\Testing\AssertableInertia as Assert;

test('successful logins update last login time and create an activity record', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $user->refresh();

    expect($user->last_login_at)->not->toBeNull();

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $user->id,
        'event_type' => UserActivity::TYPE_LOGIN,
        'action' => 'logged in',
        'page_name' => 'Login',
    ]);
});

test('a failed sign-in is written to the activity audit', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $user->id,
        'event_type' => UserActivity::TYPE_LOGIN,
        'action' => 'failed sign-in',
        'page_name' => 'Login',
    ]);
});

test('dashboard receives authenticated user with last login at', function () {
    $user = User::factory()->create([
        'last_login_at' => now()->subDay(),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('auth.user.last_login_at')
        );
});

test('authenticated page access is logged', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $user->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Dashboard',
        'route_name' => 'dashboard',
        'method' => 'GET',
    ]);
});

test('record creation actions are logged', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $superAdmin = User::factory()->create(['level_id' => $superAdminLevel->id]);

    $this->actingAs($superAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Audited User',
            'email' => 'audited-user@example.com',
            'level_id' => $adminLevel->id,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $createdUser = User::query()
        ->where('email', 'audited-user@example.com')
        ->firstOrFail();

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $superAdmin->id,
        'event_type' => UserActivity::TYPE_RECORD_CREATED,
        'action' => 'created user',
        'subject_type' => User::class,
        'subject_id' => $createdUser->id,
    ]);
});

test('only super admins can view the user activity audit page', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $superAdmin = User::factory()->create(['level_id' => $superAdminLevel->id]);
    $admin = User::factory()->create(['level_id' => $adminLevel->id]);

    UserActivity::create([
        'user_id' => $admin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Dashboard',
        'description' => 'Admin viewed Dashboard.',
        'route_name' => 'dashboard',
        'method' => 'GET',
        'path' => 'dashboard',
        'occurred_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.user-activities.index'))
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index', ['search' => 'Dashboard']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/UserActivities/Index')
            ->where('activities.data.0.user.name', $admin->name)
            ->where('activities.data.0.activities.0.page_name', 'Dashboard')
        );
});

test('activity older than three months is archived and can be viewed separately', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $superAdmin = User::factory()->create(['level_id' => $superAdminLevel->id]);

    $old = UserActivity::create([
        'user_id' => $superAdmin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Old dashboard',
        'description' => 'Old activity.',
        'route_name' => 'dashboard',
        'method' => 'GET',
        'path' => 'dashboard',
        'occurred_at' => now()->subMonths(4),
    ]);
    UserActivity::create([
        'user_id' => $superAdmin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Current dashboard',
        'description' => 'Current activity.',
        'route_name' => 'dashboard',
        'method' => 'GET',
        'path' => 'dashboard',
        'occurred_at' => now()->subDays(2),
    ]);

    $this->artisan('user-activities:archive')->assertSuccessful();

    $this->assertDatabaseMissing('user_activities', ['id' => $old->id]);
    $this->assertDatabaseHas('user_activities', ['page_name' => 'Current dashboard']);
    $this->assertDatabaseHas('user_activity_archives', [
        'activity_id' => $old->id,
        'page_name' => 'Old dashboard',
    ]);

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.archive', false)
            ->where('filters.period', '10')
            ->where('archiveCount', 1)
            ->where('activities.data.0.activities', fn ($rows) => collect($rows)->pluck('page_name')->contains('Current dashboard')
                && collect($rows)->pluck('page_name')->doesntContain('Old dashboard'))
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index', ['archive' => 1, 'period' => 'all']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.archive', true)
            ->where('filters.period', 'all')
            ->where('activities.data.0.activities.0.page_name', 'Old dashboard')
            ->where('activities.total', 1)
        );
});

test('the activity audit opens on the last 10 days and can reach further back', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $superAdmin = User::factory()->create(['level_id' => $superAdminLevel->id]);

    UserActivity::create([
        'user_id' => $superAdmin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Inside the window',
        'occurred_at' => now()->subDays(2),
    ]);
    UserActivity::create([
        'user_id' => $superAdmin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Outside the window',
        'occurred_at' => now()->subDays(20),
    ]);

    $names = function ($rows) {
        return collect($rows)->pluck('page_name');
    };

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', '10')
            ->where('filters.period_label', 'Last 10 days')
            ->where('activities.data.0.activities', fn ($rows) => $names($rows)->contains('Inside the window')
                && $names($rows)->doesntContain('Outside the window'))
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index', ['period' => 30]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', '30')
            ->where('activities.data.0.activities', fn ($rows) => $names($rows)->contains('Inside the window')
                && $names($rows)->contains('Outside the window'))
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index', ['period' => 45]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', '45')
            ->where('filters.period_label', 'Last 45 days')
        );
});

test('the activity audit shows live sign-in and password-reset tables separately', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $superAdmin = User::factory()->create(['level_id' => $superAdminLevel->id]);
    $member = User::factory()->create();

    $this->post('/login', [
        'email' => $member->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->post('/login', [
        'email' => 'missing-person@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->post('/forgot-password', ['email' => $member->email]);

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/UserActivities/Index')
            ->has('authAttempts.data')
            ->where('authFilters.kind', 'all')
            ->where('authStats.failed_sign_ins', fn ($count) => $count >= 2)
            ->where('authStats.password_resets', fn ($count) => $count >= 1)
            ->where('authAttempts.data', function ($groups) use ($member) {
                $rows = collect($groups);
                $memberGroup = $rows->firstWhere('user.email', $member->email);
                $unknownGroup = $rows->firstWhere('user.email', 'missing-person@example.com');

                $failed = collect($memberGroup['activities'] ?? [])->firstWhere('action', 'failed sign-in');

                return $memberGroup !== null
                    && collect($memberGroup['activities'])->pluck('action')->contains('failed sign-in')
                    && collect($memberGroup['activities'])->pluck('event_type')->contains(UserActivity::TYPE_PASSWORD_RESET)
                    && is_array($failed['details'] ?? null)
                    && filled($failed['details']['ip_address'] ?? null)
                    && filled($failed['details']['operating_system'] ?? null)
                    && filled($failed['details']['email'] ?? null)
                    && $unknownGroup !== null
                    && collect($unknownGroup['activities'])->pluck('action')->contains('failed sign-in');
            })
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index', ['auth_kind' => 'password_reset']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('authFilters.kind', 'password_reset')
            ->where('authAttempts.data', function ($groups) {
                return collect($groups)->every(
                    fn ($group) => collect($group['activities'])->every(
                        fn ($activity) => $activity['event_type'] === UserActivity::TYPE_PASSWORD_RESET
                    )
                );
            })
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.user-activities.index', ['auth_kind' => 'login']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('authFilters.kind', 'login')
            ->where('authAttempts.data', function ($groups) {
                return collect($groups)->every(
                    fn ($group) => collect($group['activities'])->every(
                        fn ($activity) => $activity['event_type'] === UserActivity::TYPE_LOGIN
                    )
                );
            })
        );
});
