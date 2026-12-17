<?php

use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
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
