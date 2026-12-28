<?php

use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Http;

test('only the master account can sign in as another user', function () {
    $master = userWithLevel(UserLevel::SUPER_ADMIN);
    $master->forceFill(['is_master' => true])->save();
    $otherAdmin = userWithLevel(UserLevel::SUPER_ADMIN);
    $larry = userWithLevel(UserLevel::USER);
    $larry->forceFill(['microsoft_mailbox' => 'larryd@gateway-ds.com'])->save();

    $this->actingAs($otherAdmin)
        ->post(route('admin.users.impersonate', $larry))
        ->assertForbidden();

    $this->actingAs($master)
        ->post(route('admin.users.impersonate', $master))
        ->assertForbidden();

    $larry->level?->forceFill([
        'permissions' => array_merge($larry->level->permissions ?? [], ['view-mailbox' => true]),
    ])->save();

    $this->actingAs($master)
        ->post(route('admin.users.impersonate', $larry))
        ->assertRedirect(route('mailbox.index'));

    $this->assertAuthenticatedAs($larry);

    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ]),
        'https://graph.microsoft.com/*' => Http::response(['value' => []], 200),
    ]);

    $this->get(route('mailbox.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('mailbox', 'larryd@gateway-ds.com')
            ->where('impersonation.email', $larry->email)
            ->where('auth.can.impersonateUsers', false));

    $activity = UserActivity::query()->where('user_id', $larry->id)->latest('id')->first();

    expect($activity)->not->toBeNull()
        ->and($activity->metadata['impersonated'] ?? false)->toBeTrue()
        ->and($activity->metadata['impersonator_id'] ?? null)->toBe($master->id)
        ->and($activity->metadata['impersonator_name'] ?? null)->toBe($master->name)
        ->and($activity->description)->toContain('Impersonated by '.$master->name);

    $this->delete(route('impersonation.destroy'))
        ->assertRedirect(route('admin.users.index'));

    $this->assertAuthenticatedAs($master);
});

test('impersonating a user without mailbox access opens a page they can use', function () {
    $master = userWithLevel(UserLevel::SUPER_ADMIN);
    $master->forceFill(['is_master' => true])->save();
    $client = userWithLevel(UserLevel::CLIENT);

    $this->actingAs($master)
        ->post(route('admin.users.impersonate', $client))
        ->assertRedirect(route('portal.index'));

    $this->assertAuthenticatedAs($client);
});

test('the master flag cannot be changed from the user form', function () {
    $master = userWithLevel(UserLevel::SUPER_ADMIN);
    $master->forceFill(['is_master' => true, 'name' => 'Ricardo Scarpim'])->save();

    $master->fill(['is_master' => false, 'name' => 'Changed'])->save();

    expect($master->fresh()->is_master)->toBeTrue()
        ->and($master->fresh()->name)->toBe('Changed')
        ->and($master->fresh()->isSuperAdmin())->toBeTrue();
});

test('a signed-in user cannot return to a master account they never left', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete(route('impersonation.destroy'))
        ->assertForbidden();
});
