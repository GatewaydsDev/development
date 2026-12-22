<?php

use App\Mail\TwoFactorCodeMail;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ArraySmsSender;

beforeEach(function () {
    RateLimiter::clear('two-factor-send-ip:127.0.0.1');
    RateLimiter::clear('two-factor-send-phone:+15705550199');
});

function twoFactorSms(): ArraySmsSender
{
    $sender = new ArraySmsSender;
    app()->instance(SmsSender::class, $sender);

    return $sender;
}

function mailedCode(): string
{
    $mail = Mail::sent(TwoFactorCodeMail::class)->last();

    return $mail->code;
}

test('phone numbers are stored in e164 and masked', function () {
    expect(PhoneNumber::e164('(570) 555-0199'))->toBe('+15705550199')
        ->and(PhoneNumber::e164('+1 570 555 0199'))->toBe('+15705550199')
        ->and(PhoneNumber::e164('555'))->toBeNull()
        ->and(PhoneNumber::mask('+15705550199'))->toBe('***-***-0199')
        ->and(PhoneNumber::maskEmail('ricardo@example.com'))->toBe('r***@example.com');
});

test('a mobile number is verified before it can be used', function () {
    $sender = twoFactorSms();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone'), ['phone' => '555', 'sms_consent' => true])
        ->assertSessionHasErrors('phone');

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone'), ['phone' => '(570) 555-0199', 'sms_consent' => false])
        ->assertSessionHasErrors('sms_consent');

    expect($sender->messages)->toBeEmpty();

    $this->actingAs($user)
        ->put(route('profile.two-factor.update'), ['enabled' => true, 'channel' => 'sms'])
        ->assertSessionHasErrors('channel');

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone'), ['phone' => '(570) 555-0199', 'sms_consent' => true])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($sender->latestCode())->toHaveLength(6)
        ->and($sender->messages[0]['message'])->toContain('Gateway Door Systems LLC')
        ->and($sender->messages[0]['message'])->toContain('STOP')
        ->and($sender->messages[0]['message'])->toContain('HELP')
        ->and($user->fresh()->phone_verified_at)->toBeNull();

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone.confirm'), ['code' => '000000'])
        ->assertSessionHasErrors('code');

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone.confirm'), ['code' => $sender->latestCode()])
        ->assertRedirect();

    $user->refresh();

    expect($user->two_factor_phone)->toBe('+15705550199')
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and($user->getRawOriginal('two_factor_phone'))->not->toBe('+15705550199');
});

test('the master account uses a sign-in code when it is turned on', function () {
    Mail::fake();
    $user = User::factory()->create([
        'is_master' => true,
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    Mail::assertSent(TwoFactorCodeMail::class, fn (TwoFactorCodeMail $mail): bool => $mail->hasTo($user->email));

    $this->post('/two-factor', ['code' => mailedCode()]);
    $this->assertAuthenticatedAs($user);
});

test('the master account signs in without a code when sign-in codes are off', function () {
    Mail::fake();
    $user = User::factory()->create([
        'is_master' => true,
        'two_factor_enabled' => false,
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    Mail::assertNothingSent();
});

test('an unverified email still receives the sign-in code', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->actingAs($user)
        ->put(route('profile.two-factor.update'), ['enabled' => true, 'channel' => 'email'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->post('/logout');

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    $this->post('/two-factor', ['code' => mailedCode()]);
    $this->assertAuthenticatedAs($user);
});

test('password login stays pending until the code is confirmed', function () {
    Mail::fake();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/TwoFactor')
            ->where('channel', 'email')
            ->where('masked', PhoneNumber::maskEmail($user->email))
            ->has('channels', 1));

    $challenge = TwoFactorChallenge::query()->first();

    expect($challenge)->not->toBeNull()
        ->and($challenge->code_hash)->not->toBe(mailedCode())
        ->and($challenge->code_hash)->toHaveLength(64);

    $this->post('/two-factor', ['code' => mailedCode()]);

    $this->assertAuthenticatedAs($user);
    expect($challenge->fresh()->consumed_at)->not->toBeNull();
});

test('the sign-in code can switch between text and email', function () {
    Mail::fake();
    $sender = twoFactorSms();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
        'two_factor_phone' => '+15705550199',
        'phone_verified_at' => now(),
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $emailCode = mailedCode();

    $this->post(route('two-factor.send'), ['channel' => 'sms'])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($sender->latestCode())->toHaveLength(6)
        ->and($sender->messages[0]['to'])->toBe('+15705550199');

    $this->post('/two-factor', ['code' => $emailCode])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post('/two-factor', ['code' => $sender->latestCode()]);
    $this->assertAuthenticatedAs($user);
});

test('wrong expired and repeated codes are rejected', function () {
    Mail::fake();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $activity = UserActivity::query()->where('action', 'failed two-factor')->first();
    expect($activity)->not->toBeNull()
        ->and(json_encode($activity->metadata))->not->toContain(mailedCode());

    $this->travel(11)->minutes();
    $this->post('/two-factor', ['code' => mailedCode()])->assertSessionHasErrors('code');
    $this->assertGuest();
});

test('five wrong codes lock the challenge', function () {
    Mail::fake();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    foreach (range(1, 5) as $attempt) {
        $this->post('/two-factor', ['code' => '11111'.$attempt])->assertSessionHasErrors('code');
    }

    $this->post('/two-factor', ['code' => mailedCode()])->assertSessionHasErrors('code');
    $this->assertGuest();
    expect(TwoFactorChallenge::query()->first()->consumed_at)->not->toBeNull();
});

test('resend waits and then stops after too many sends', function () {
    Mail::fake();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->post(route('two-factor.send'), ['channel' => 'email'])
        ->assertSessionHasErrors('channel');

    foreach (range(1, 4) as $ignored) {
        $this->travel(61)->seconds();
        $this->post(route('two-factor.send'), ['channel' => 'email'])->assertRedirect();
    }

    $this->travel(61)->seconds();
    $this->post(route('two-factor.send'), ['channel' => 'email'])
        ->assertSessionHasErrors('channel');
});

test('the phone api returns a challenge instead of a token', function () {
    Mail::fake();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $login = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'phone',
    ])->assertOk()->assertJsonPath('two_factor', true);

    expect($login->json('token'))->toBeNull()
        ->and($login->json('challenge'))->not->toBeEmpty();

    $this->postJson('/api/auth/two-factor/send', [
        'challenge' => $login->json('challenge'),
        'channel' => 'email',
    ])->assertStatus(422);

    $this->postJson('/api/auth/two-factor', [
        'challenge' => $login->json('challenge'),
        'code' => mailedCode(),
        'device_name' => 'phone',
    ])->assertOk()->assertJsonStructure(['token', 'user']);
});

test('the sign-in code goes to the selected contact email', function () {
    Mail::fake();
    $user = User::factory()->create([
        'email' => 'username.login@example.com',
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);
    $user->emails()->create([
        'email' => 'codes@example.com',
        'is_primary' => true,
        'is_two_factor' => true,
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/TwoFactor')
            ->where('channel', 'email')
            ->where('masked', PhoneNumber::maskEmail('codes@example.com')));

    Mail::assertSent(TwoFactorCodeMail::class, fn (TwoFactorCodeMail $mail): bool => $mail->hasTo('codes@example.com'));
    Mail::assertNotSent(TwoFactorCodeMail::class, fn (TwoFactorCodeMail $mail): bool => $mail->hasTo($user->email));

    $this->post('/two-factor', ['code' => mailedCode()]);
    $this->assertAuthenticatedAs($user);
});
