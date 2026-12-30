<?php

use App\Models\SecurityIncidentReport;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use App\Support\LoginLockout;
use App\Support\SystemUseNotice;

test('the physical access checklist is published in the security manual', function () {
    $this->assertDatabaseHas('security_manuals', [
        'title' => 'Physical access checklist',
        'is_published' => true,
    ]);
});

test('a privileged account without sign-in codes can open the workspace', function () {
    config(['auth.privileged_two_factor' => true]);
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'email_verified_at' => now(),
    ]);
    $user->forceFill(['two_factor_enabled' => false])->save();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();
});

test('local pages allow the vite development scripts in the report-only policy', function () {
    $this->app['env'] = 'local';

    $policy = (string) $this->get(route('login'))->headers->get('Content-Security-Policy-Report-Only');

    expect($policy)->toContain('http://[::1]:5173')
        ->and($policy)->toContain('http://127.0.0.1:5173')
        ->and($policy)->toContain('ws://[::1]:5173');
});

test('testing pages keep the report-only script policy on this origin', function () {
    $policy = (string) $this->get(route('login'))->headers->get('Content-Security-Policy-Report-Only');

    expect($policy)->toContain("script-src 'self'")
        ->and($policy)->not->toContain('http://[::1]:5173');
});

test('the sign-in page shows the system use notice', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(SystemUseNotice::TEXT, false);
});

test('the workspace stays locked until the password is confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('session.unlock'), ['password' => 'not-the-password'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('password');

    $this->actingAs($user)
        ->postJson(route('session.unlock'), ['password' => 'password'])
        ->assertNoContent();

    $this->assertAuthenticatedAs($user);
});

test('three wrong unlock passwords sign the user out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('session.unlock'), ['password' => 'not-the-password'])
        ->assertStatus(422)
        ->assertJsonPath('errors.password.0', 'That password is incorrect. 2 attempts remaining.');

    $this->actingAs($user)
        ->postJson(route('session.unlock'), ['password' => 'not-the-password'])
        ->assertStatus(422)
        ->assertJsonPath('errors.password.0', 'That password is incorrect. 1 attempt remaining.');

    $this->actingAs($user)
        ->postJson(route('session.unlock'), ['password' => 'not-the-password'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Too many unlock attempts. Sign in again.');

    $this->assertGuest();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Too many unlock attempts. Sign in again.', false);
});

test('an idle session is signed out on the server', function () {
    config(['session.idle_timeout_minutes' => 15]);
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('profile.edit'));

    $this->travel(16)->minutes();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertRedirect(route('login'));
});

test('a denied permission is written to the activity log', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $user->id,
        'event_type' => UserActivity::TYPE_ACCESS_DENIED,
        'action' => 'permission denied',
    ]);
});

test('the sign-in notice can be replaced from configuration', function () {
    config(['security.system_use_notice' => 'Custom authorized use sentence.']);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Custom authorized use sentence.', false);
});

test('a session ends when its absolute lifetime is reached', function () {
    config([
        'session.absolute_timeout_minutes' => 10,
        'session.idle_timeout_minutes' => 1000,
    ]);
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();

    $this->travel(11)->minutes();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertRedirect(route('login'));
});

test('a password change keeps this session and ends an older one', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();

    $this->put(route('password.update'), [
        'current_password' => 'password',
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->sessions_invalid_before)->not->toBeNull();

    session(['authenticated_at' => now()->subMinutes(5)->getTimestamp()]);

    $this->get(route('profile.edit'))->assertRedirect(route('login'));
});

test('deactivating an account ends its open session', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();

    $this->travel(1)->seconds();
    app(LoginLockout::class)->setStatus($user, LoginLockout::DEACTIVATED, 'user_management');

    $this->get(route('profile.edit'))->assertRedirect(route('login'));
});

test('three failed sign-ins open a security incident', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create([
        'level_id' => $level->id,
        'email' => 'lockout-incident@example.com',
    ]);

    foreach (range(1, 3) as $ignored) {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    expect($user->fresh()->account_status)->toBe(LoginLockout::BLOCKED);
    $this->assertDatabaseHas('security_incident_reports', [
        'user_id' => $user->id,
        'category' => 'other',
        'urgency' => 'high',
        'status' => 'open',
    ]);
    expect(SecurityIncidentReport::query()->where('user_id', $user->id)->value('description'))
        ->toContain('failed sign-in attempts');
});

test('old temporary files are removed and fresh ones stay', function () {
    $old = sys_get_temp_dir().'/gateway-ocr-pest-old';
    $fresh = sys_get_temp_dir().'/gateway-ocr-pest-fresh';
    file_put_contents($old, 'old');
    file_put_contents($fresh, 'fresh');
    touch($old, time() - 90000);

    try {
        $this->artisan('security:prune-temporary-files')->assertSuccessful();

        expect(is_file($old))->toBeFalse()
            ->and(is_file($fresh))->toBeTrue();
    } finally {
        @unlink($old);
        @unlink($fresh);
    }
});
