<?php

use App\Models\MicrosoftAccount;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Http;

function microsoftAdmin(): User
{
    $admin = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
        'email' => 'owner.admin@example.com',
    ]);

    $admin->forceFill([
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'microsoft_tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'microsoft_client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'microsoft_client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
        'microsoft_client_secret' => 'saved-microsoft-secret~',
    ])->save();

    MicrosoftAccount::query()->where('username', 'ricardo@gateway-ds.com')->first()?->forceFill([
        'mailbox' => 'ricardo@gateway-ds.com',
        'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
        'client_secret' => 'saved-microsoft-secret~',
    ])->save();

    MicrosoftAccount::query()->where('username', 'larryd@gateway-ds.com')->first()?->forceFill([
        'mailbox' => 'larryd@gateway-ds.com',
        'tenant_id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
        'client_id' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
        'client_secret_id' => 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee',
        'client_secret' => 'larry-microsoft-secret~',
    ])->save();

    return $admin;
}

test('selecting a microsoft user name returns the saved application fields', function () {
    $admin = microsoftAdmin();

    $this->actingAs($admin)
        ->postJson(route('admin.users.microsoft-credentials'), [
            'username' => 'ricardo@gateway-ds.com',
        ])
        ->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonPath('mailbox', 'ricardo@gateway-ds.com')
        ->assertJsonPath('tenant_id', 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa')
        ->assertJsonPath('client_id', 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb')
        ->assertJsonPath('client_secret_id', 'fa44d424-097c-4cd6-80f1-054ec9f5aefd')
        ->assertJsonPath('client_secret', 'saved-microsoft-secret~');

    $this->actingAs($admin)
        ->postJson(route('admin.users.microsoft-credentials'), [
            'username' => 'larryd@gateway-ds.com',
        ])
        ->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonPath('mailbox', 'larryd@gateway-ds.com')
        ->assertJsonPath('tenant_id', 'cccccccc-cccc-cccc-cccc-cccccccccccc')
        ->assertJsonPath('client_id', 'dddddddd-dddd-dddd-dddd-dddddddddddd')
        ->assertJsonPath('client_secret_id', 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee')
        ->assertJsonPath('client_secret', 'larry-microsoft-secret~');
});

test('microsoft user names are listed on the user form for a microsoft manager', function () {
    $admin = microsoftAdmin();

    $this->actingAs($admin)
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Create')
            ->where('microsoftUsernames', fn ($names) => collect($names)->contains('larryd@gateway-ds.com')
                && collect($names)->contains('ricardo@gateway-ds.com')
                && collect($names)->contains('sales@gateway-ds.com')
                && collect($names)->doesntContain('email@email.com')
                && collect($names)->doesntContain('owner.admin@example.com')));
});

test('a microsoft connection test succeeds when microsoft accepts the credentials and mailbox', function () {
    $admin = microsoftAdmin();

    Http::fake([
        'login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ]),
        'graph.microsoft.com/*' => Http::response([
            'id' => 'inbox',
            'displayName' => 'Inbox',
        ]),
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.users.microsoft-connection-test'), [
            'username' => 'ricardo@gateway-ds.com',
            'mailbox' => 'ricardo@gateway-ds.com',
            'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'client_secret' => '',
            'user_id' => $admin->id,
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('message', 'Microsoft 365 connection succeeded for ricardo@gateway-ds.com.');
});

test('a microsoft connection test reports rejected credentials', function () {
    $admin = microsoftAdmin();

    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['error' => 'invalid_client'], 401),
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.users.microsoft-connection-test'), [
            'mailbox' => 'ricardo@gateway-ds.com',
            'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'client_secret' => 'wrong-secret~',
        ])
        ->assertStatus(422)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('message', 'Microsoft 365 rejected the application credentials.');
});

test('users who cannot manage microsoft 365 cannot load credentials or test the connection', function () {
    $admin = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::ADMIN])->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.users.microsoft-credentials'), [
            'username' => 'ricardo@gateway-ds.com',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->postJson(route('admin.users.microsoft-connection-test'), [
            'mailbox' => 'ricardo@gateway-ds.com',
        ])
        ->assertForbidden();
});
