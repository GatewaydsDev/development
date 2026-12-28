<?php

use App\Models\User;
use App\Models\UserActivity;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Services\Sms\SmsSender;
use App\Support\PasswordResetGuard;
use App\Support\RobotChallenge;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ArraySmsSender;

beforeEach(function () {
    Http::fake([
        'https://api.pwnedpasswords.com/*' => Http::response('', 200),
    ]);
    RateLimiter::clear('password-reset-ip:127.0.0.1');
});

function resetSms(): ArraySmsSender
{
    $sender = new ArraySmsSender;
    app()->instance(SmsSender::class, $sender);

    return $sender;
}

function issuedResetToken(User $user): string
{
    $token = null;

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ForgotPassword')
            ->where('securityNotice', 'Authorized use only. Gateway Door Systems LLC may monitor sign-in and workspace activity. Do not continue if you are not authorized.')
            ->missing('phoneRequired')
        );
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('reset password requests require a valid email address', function () {
    Notification::fake();

    $this->from('/forgot-password')
        ->post('/forgot-password', ['email' => ''])
        ->assertRedirect('/forgot-password')
        ->assertSessionHasErrors('email');

    $this->from('/forgot-password')
        ->post('/forgot-password', ['email' => 'not-an-email'])
        ->assertRedirect('/forgot-password')
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

test('reset password requests refuse an email that does not belong to an account', function () {
    Notification::fake();

    $known = User::factory()->create();

    $this->post('/forgot-password', ['email' => $known->email])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);

    $this->post('/forgot-password', ['email' => 'missing@example.com'])
        ->assertSessionHasErrors(['email' => PasswordResetGuard::UNKNOWN_ACCOUNT]);

    Notification::assertSentTo($known, ResetPasswordNotification::class);
    Notification::assertCount(1);
});

test('reset password requests refuse a blocked or deactivated account', function () {
    Notification::fake();

    $blocked = User::factory()->create();
    $deactivated = User::factory()->create();
    $blocked->forceFill(['account_status' => 'blocked'])->save();
    $deactivated->forceFill(['account_status' => 'deactivated'])->save();

    $this->post('/forgot-password', ['email' => $blocked->email])
        ->assertSessionHasErrors(['email' => PasswordResetGuard::INELIGIBLE_ACCOUNT]);
    $this->post('/forgot-password', ['email' => $deactivated->email])
        ->assertSessionHasErrors(['email' => PasswordResetGuard::INELIGIBLE_ACCOUNT]);

    Notification::assertNothingSent();
});

test('reset password requests require the robot check', function () {
    Notification::fake();
    config(['services.robot_challenge' => true]);

    $user = User::factory()->create();

    $this->get('/forgot-password')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ForgotPassword')
            ->where('robotChallenge.prompt', fn ($prompt) => is_string($prompt) && str_starts_with($prompt, 'Click every '))
            ->has('robotChallenge.tiles', 16)
        );

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHasErrors('captcha');

    Notification::assertNothingSent();
});

test('reset password requests accept a completed click robot check', function () {
    Notification::fake();
    config(['services.robot_challenge' => true]);

    $user = User::factory()->create();
    $challenge = RobotChallenge::make();
    $payload = json_decode(Crypt::decryptString($challenge['token']), true);

    $this->withSession([
        'password_reset_started_at' => now()->getTimestamp(),
        'password_reset_challenge_id' => $challenge['id'],
    ]);
    $this->travel(4)->seconds();

    $this->post('/forgot-password', [
        'email' => $user->email,
        'challenge_token' => $challenge['token'],
        'challenge_answer' => implode(',', $payload['answers']),
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('an account with a phone number still receives the reset email without asking for the phone first', function () {
    Notification::fake();

    $user = User::factory()->create();
    $user->phones()->create([
        'country' => 'US',
        'phone' => '(201) 555-0100',
        'is_primary' => true,
    ]);

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS)
        ->assertSessionMissing('password_reset_phone');

    Notification::assertSentTo($user, ResetPasswordNotification::class);

    $this->get('/forgot-password')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ForgotPassword')
            ->missing('phoneRequired')
        );
});

test('reset tokens are stored hashed and bound to the user', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    $token = issuedResetToken($user);
    $row = DB::table('password_reset_tokens')->where('email', $user->email)->first();

    expect($token)->toMatch('/^[a-f0-9]{64}$/')
        ->and($row)->not->toBeNull()
        ->and($row->token)->not->toBe($token)
        ->and($row->token)->toBe(hash_hmac('sha256', $token, (string) config('app.key')))
        ->and((int) $row->user_id)->toBe((int) $user->id);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $response = $this->get('/reset-password/'.$notification->token.'?email='.urlencode($user->email));

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/ResetPassword')
                ->where('securityNotice', 'Authorized use only. Gateway Door Systems LLC may monitor sign-in and workspace activity. Do not continue if you are not authorized.')
            );

        return true;
    });
});

test('reset password screen rejects invalid or mismatched tokens', function () {
    Notification::fake();

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($otherUser) {
        $this
            ->get('/reset-password/'.$notification->token.'?email='.urlencode($otherUser->email))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetLinkInvalid'));

        $this
            ->get('/reset-password/not-a-valid-token?email='.urlencode($otherUser->email))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetLinkInvalid'));

        return true;
    });
});

test('reset password email uses custom html and text views', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $mail = $notification->toMail($user);
        $envelope = $mail->envelope();
        $content = $mail->content();

        expect($envelope->subject)->toBe('password retrieve');
        expect($envelope->tags)->toBe(['password-reset']);
        expect($envelope->metadata)->toHaveKey('email_type', 'password-reset');
        expect($mail->hasTo($user->email))->toBeTrue();
        expect($content->view)->toBe('emails.password-reset-html');
        expect($content->text)->toBe('emails.password-reset-text');
        expect($mail->resetUrl)->toContain('/reset-password/');
        expect($mail->expiresInMinutes)->toBe(config('auth.passwords.users.expire'));
        expect($mail->userEmail)->toBe($user->email);

        return true;
    });
});

test('opening a reset link sends a phone code when a phone is on file', function () {
    Notification::fake();
    $sms = resetSms();

    $user = User::factory()->create();
    $user->phones()->create([
        'country' => 'US',
        'phone' => '(201) 555-0100',
        'is_primary' => true,
    ]);

    $this->post('/forgot-password', ['email' => $user->email]);
    $token = issuedResetToken($user);

    $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ResetPassword')
            ->where('phoneChallenge.masked', '***-***-0100')
        );

    expect($sms->messages)->toHaveCount(1)
        ->and($sms->messages[0]['to'])->toBe('+12015550100');
});

test('a password reset link expires after 10 minutes', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    $token = issuedResetToken($user);

    $this->travel(11)->minutes();

    $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetLinkInvalid'));
});

test('a new reset request invalidates the previous token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);
    $first = issuedResetToken($user);

    $this->post('/forgot-password', ['email' => $user->email]);

    $this->get('/reset-password/'.$first.'?email='.urlencode($user->email))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetLinkInvalid'));
});

test('the reset email is sent from the account microsoft 365 mailbox', function () {
    config([
        'services.microsoft.tenant_id' => 'tenant-id',
        'services.microsoft.client_id' => 'client-id',
        'services.microsoft.client_secret' => 'client-secret',
    ]);

    Http::fake([
        'https://api.pwnedpasswords.com/*' => Http::response('', 200),
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ]),
        'https://graph.microsoft.com/*' => Http::response('', 202),
    ]);

    $user = User::factory()->create([
        'email' => 'reset-larry@gateway-ds.com',
        'microsoft_mailbox' => 'larryd@gateway-ds.com',
    ]);

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);

    Http::assertSent(function ($request) use ($user) {
        $path = rawurldecode((string) (parse_url($request->url(), PHP_URL_PATH) ?? ''));

        if ($request->method() !== 'POST' || ! str_ends_with($path, '/users/larryd@gateway-ds.com/sendMail')) {
            return false;
        }

        $message = $request->data()['message'];

        return $message['toRecipients'][0]['emailAddress']['address'] === $user->email
            && $message['from']['emailAddress']['address'] === 'larryd@gateway-ds.com'
            && $message['subject'] === 'password retrieve'
            && str_contains($message['body']['content'], '/reset-password/')
            && str_contains($message['body']['content'], '10 minutes')
            && str_contains($message['body']['content'], 'larryd@gateway-ds.com');
    });
});

test('the reset email uses the machine microsoft 365 mailbox when the account has none', function () {
    config([
        'services.microsoft.tenant_id' => 'tenant-id',
        'services.microsoft.client_id' => 'client-id',
        'services.microsoft.client_secret' => 'client-secret',
    ]);

    Http::fake([
        'https://api.pwnedpasswords.com/*' => Http::response('', 200),
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ]),
        'https://graph.microsoft.com/*' => Http::response('', 202),
    ]);

    User::factory()->create([
        'is_master' => true,
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);
    $user = User::factory()->create([
        'email' => 'reset-user@gateway-ds.com',
    ]);

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);

    Http::assertSent(function ($request) use ($user) {
        $path = rawurldecode((string) (parse_url($request->url(), PHP_URL_PATH) ?? ''));

        if ($request->method() !== 'POST' || ! str_ends_with($path, '/users/ricardo@gateway-ds.com/sendMail')) {
            return false;
        }

        $message = $request->data()['message'];

        return $message['toRecipients'][0]['emailAddress']['address'] === $user->email
            && $message['from']['emailAddress']['address'] === 'ricardo@gateway-ds.com'
            && $message['subject'] === 'password retrieve';
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();
    $user->createToken('old-phone');

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'Gateway-Pass1!',
            'password_confirmation' => 'Gateway-Pass1!',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });

    $user->refresh();

    expect(Hash::check('Gateway-Pass1!', $user->password))->toBeTrue()
        ->and($user->sessions_invalid_before)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();

    Notification::assertSentTo($user, PasswordChangedNotification::class);

    $this->get('/reset-password/'.issuedResetToken($user).'?email='.urlencode($user->email))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetLinkInvalid'));
});

test('password reset requires the phone code after the emailed link', function () {
    Notification::fake();
    $sms = resetSms();

    $user = User::factory()->create();
    $user->phones()->create([
        'country' => 'US',
        'phone' => '2015550100',
        'is_primary' => true,
    ]);

    $this->post('/forgot-password', ['email' => $user->email]);
    $token = issuedResetToken($user);

    $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))->assertOk();

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
    ])->assertSessionHasErrors('code');

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'code' => $sms->latestCode(),
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
    ])->assertRedirect(route('login'));

    expect(Hash::check('Gateway-Pass1!', $user->refresh()->password))->toBeTrue();
});

test('password reset rejects a reused password', function () {
    Notification::fake();

    $user = User::factory()->create([
        'password' => Hash::make('Gateway-Pass1!'),
    ]);

    $this->post('/forgot-password', ['email' => $user->email]);
    $token = issuedResetToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
    ])->assertSessionHasErrors('password');
});

test('password reset requests are limited per email', function () {
    Notification::fake();

    $user = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);
    }

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', PasswordResetGuard::GENERIC_STATUS);

    Notification::assertSentToTimes($user, ResetPasswordNotification::class, 3);
});

test('password reset events are written to the audit log without secrets', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);
    $token = issuedResetToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Gateway-Pass1!',
        'password_confirmation' => 'Gateway-Pass1!',
    ])->assertRedirect(route('login'));

    $rows = UserActivity::query()->where('event_type', UserActivity::TYPE_PASSWORD_RESET)->get();

    expect($rows)->not->toBeEmpty()
        ->and($rows->pluck('ip_address')->filter()->isNotEmpty())->toBeTrue();

    foreach ($rows as $row) {
        $encoded = json_encode($row->metadata);

        expect($encoded)->not->toContain('Gateway-Pass1!')
            ->and($encoded)->not->toContain($token);
    }
});
