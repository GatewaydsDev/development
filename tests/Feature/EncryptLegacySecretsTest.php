<?php

use App\Models\AppSetting;
use App\Models\User;
use App\Support\UserDefaults;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

test('legacy plaintext secrets stay readable and the command encrypts them in place', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update([
        'microsoft_client_secret' => 'plain-mailbox-secret',
    ]);

    AppSetting::query()->create([
        'key' => 'user_defaults.password',
        'value' => 'plain-default-password',
    ]);

    expect($user->fresh()->microsoft_client_secret)->toBe('plain-mailbox-secret')
        ->and(UserDefaults::password())->toBe('plain-default-password');

    $this->artisan('app:encrypt-legacy-secrets')->assertSuccessful();

    $stored = DB::table('users')->where('id', $user->id)->value('microsoft_client_secret');

    expect($stored)->not->toBe('plain-mailbox-secret')
        ->and(Crypt::decryptString($stored))->toBe('plain-mailbox-secret')
        ->and($user->fresh()->microsoft_client_secret)->toBe('plain-mailbox-secret')
        ->and(UserDefaults::password())->toBe('plain-default-password')
        ->and(DB::table('app_settings')->where('key', 'user_defaults.password')->value('value'))->not->toBe('plain-default-password');

    $this->artisan('app:encrypt-legacy-secrets')->assertSuccessful();

    expect(DB::table('users')->where('id', $user->id)->value('microsoft_client_secret'))->toBe($stored);
});
