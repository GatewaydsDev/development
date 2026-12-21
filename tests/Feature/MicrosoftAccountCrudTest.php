<?php

use App\Models\MicrosoftAccount;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\MicrosoftAccountCatalog;
use Illuminate\Support\Facades\Http;

function microsoftAccountManager(): User
{
    return User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
    ]);
}

function microsoftDirectoryToken(array $roles): string
{
    $encode = fn (array $value): string => rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');

    return $encode(['alg' => 'none', 'typ' => 'JWT']).'.'.$encode(['roles' => $roles]).'.sig';
}

test('the microsoft 365 account list shows the three company accounts', function () {
    $admin = microsoftAccountManager();

    $this->actingAs($admin)
        ->get(route('admin.microsoft-accounts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/MicrosoftAccounts/Index')
            ->where('accounts.data', fn ($rows) => collect($rows)->pluck('username')->contains('ricardo@gateway-ds.com')
                && collect($rows)->pluck('username')->contains('larryd@gateway-ds.com')
                && collect($rows)->pluck('username')->contains('sales@gateway-ds.com')));
});

test('a microsoft manager can add update and delete a microsoft 365 account', function () {
    $admin = microsoftAccountManager();

    $this->actingAs($admin)
        ->post(route('admin.microsoft-accounts.store'), [
            'username' => 'office@gateway-ds.com',
            'mailbox' => 'office@gateway-ds.com',
            'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
            'client_secret' => 'office-microsoft-secret~',
        ])
        ->assertRedirect();

    $account = MicrosoftAccount::query()->where('username', 'office@gateway-ds.com')->firstOrFail();

    expect($account->mailbox)->toBe('office@gateway-ds.com')
        ->and($account->client_secret)->toBe('office-microsoft-secret~')
        ->and($account->getRawOriginal('client_secret'))->not->toBe('office-microsoft-secret~');

    $this->actingAs($admin)
        ->patch(route('admin.microsoft-accounts.update', $account), [
            'username' => 'office@gateway-ds.com',
            'mailbox' => 'office@gateway-ds.com',
            'tenant_id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
            'client_secret' => '',
        ])
        ->assertRedirect();

    expect($account->fresh()->tenant_id)->toBe('cccccccc-cccc-cccc-cccc-cccccccccccc')
        ->and($account->fresh()->client_secret)->toBe('office-microsoft-secret~');

    $this->actingAs($admin)
        ->delete(route('admin.microsoft-accounts.destroy', $account))
        ->assertRedirect(route('admin.microsoft-accounts.index', absolute: false));

    expect(MicrosoftAccount::query()->where('username', 'office@gateway-ds.com')->exists())->toBeFalse();
});

test('a microsoft manager can test a saved microsoft 365 account from the list', function () {
    $admin = microsoftAccountManager();
    $account = MicrosoftAccount::query()->where('username', 'ricardo@gateway-ds.com')->firstOrFail();
    $account->forceFill([
        'mailbox' => 'ricardo@gateway-ds.com',
        'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'client_secret' => 'saved-microsoft-secret~',
    ])->save();

    $token = microsoftDirectoryToken(['Mail.Send', 'Mail.Read', 'User.Read.All']);

    Http::fake([
        'login.microsoftonline.com/*' => Http::response([
            'access_token' => $token,
            'expires_in' => 3600,
        ]),
        'graph.microsoft.com/*mailFolders/inbox*' => Http::response([
            'id' => 'inbox',
            'displayName' => 'Inbox',
            'unreadItemCount' => 4,
            'totalItemCount' => 12,
            'sizeInBytes' => 2048,
        ]),
        'graph.microsoft.com/*authentication/methods*' => Http::response([
            'value' => [],
        ]),
        'graph.microsoft.com/*userRegistrationDetails*' => Http::response([
            'isMfaRegistered' => true,
        ]),
        'graph.microsoft.com/v1.0/users/*' => Http::response([
            'displayName' => 'Ricardo Scarpim',
            'jobTitle' => 'Owner',
            'accountEnabled' => true,
            'signInActivity' => [
                'lastSignInDateTime' => '2026-12-20T15:00:00Z',
            ],
        ]),
        'graph.microsoft.com/*applications*' => Http::response([
            'value' => [[
                'passwordCredentials' => [[
                    'keyId' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
                    'endDateTime' => '2027-06-01T00:00:00Z',
                ]],
            ]],
        ]),
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.microsoft-accounts.test', $account))
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('account.display_name', 'Ricardo Scarpim')
        ->assertJsonPath('account.job_title', 'Owner')
        ->assertJsonPath('account.account_status', 'active')
        ->assertJsonPath('account.permission_granted', 3);

    expect($account->fresh()->last_tested_at)->not->toBeNull()
        ->and($account->fresh()->last_test_ok)->toBeTrue()
        ->and($account->fresh()->graph_metadata['display_name'] ?? null)->toBe('Ricardo Scarpim');
});

test('a microsoft account test keeps the connection result when extra graph permissions are missing', function () {
    $admin = microsoftAccountManager();
    $account = MicrosoftAccount::query()->where('username', 'larryd@gateway-ds.com')->firstOrFail();
    $account->forceFill([
        'mailbox' => 'larryd@gateway-ds.com',
        'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'client_secret' => 'saved-microsoft-secret~',
    ])->save();

    Http::fake([
        'login.microsoftonline.com/*' => Http::response([
            'access_token' => microsoftDirectoryToken(['Mail.Send', 'Mail.Read']),
            'expires_in' => 3600,
        ]),
        'graph.microsoft.com/*mailFolders/inbox*' => Http::response([
            'id' => 'inbox',
            'displayName' => 'Inbox',
        ]),
        'graph.microsoft.com/*' => Http::response(['error' => ['code' => 'Authorization_RequestDenied']], 403),
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.microsoft-accounts.test', $account))
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('account.account_status', 'unknown')
        ->assertJsonPath('account.mfa_status.status', 'permission_required');
});

test('missing microsoft 365 account settings are filled from the saved company application', function () {
    $ricardo = MicrosoftAccount::query()->where('username', 'ricardo@gateway-ds.com')->firstOrFail();
    $ricardo->forceFill([
        'mailbox' => 'ricardo@gateway-ds.com',
        'tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'client_secret_id' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
        'client_secret' => 'saved-microsoft-secret~',
    ])->save();

    MicrosoftAccount::query()->whereIn('username', [
        'larryd@gateway-ds.com',
        'sales@gateway-ds.com',
    ])->update([
        'tenant_id' => null,
        'client_id' => null,
        'client_secret_id' => null,
        'client_secret' => null,
    ]);

    MicrosoftAccountCatalog::seedDefaults();

    foreach (['larryd@gateway-ds.com', 'sales@gateway-ds.com'] as $username) {
        $account = MicrosoftAccount::query()->where('username', $username)->firstOrFail();

        expect($account->tenant_id)->toBe('aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa')
            ->and($account->client_id)->toBe('bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb')
            ->and($account->client_secret_id)->toBe('fa44d424-097c-4cd6-80f1-054ec9f5aefd')
            ->and($account->client_secret)->toBe('saved-microsoft-secret~');
    }
});

test('users who cannot manage microsoft 365 cannot open the account list', function () {
    $user = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::ADMIN])->id,
    ]);

    $this->actingAs($user)
        ->get(route('admin.microsoft-accounts.index'))
        ->assertForbidden();
});
