<?php

use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\MicrosoftGraphMailService;
use App\Services\Sms\SmsSender;
use App\Services\TwoFactorAuthentication;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ArraySmsSender;

beforeEach(function () {
    RateLimiter::clear('two-factor-send-ip:127.0.0.1');
    RateLimiter::clear('two-factor-send-phone:+15705550199');
    fakeTwoFactorMail();
});

function twoFactorSms(): ArraySmsSender
{
    $sender = new ArraySmsSender;
    app()->instance(SmsSender::class, $sender);

    return $sender;
}

function fakeTwoFactorMail(): object
{
    $sent = new class
    {
        /** @var list<array{from: string, fromName: string, to: string, subject: string, html: string}> */
        public array $messages = [];

        public function latestCode(): string
        {
            $html = $this->messages[array_key_last($this->messages)]['html'] ?? '';
            preg_match('/sign-in code is (?:<strong>)?(\d{6})/', $html, $matches);

            return $matches[1] ?? '';
        }
    };

    app()->instance(MicrosoftGraphMailService::class, new class($sent) extends MicrosoftGraphMailService
    {
        private ?User $actor = null;

        public function __construct(private object $sent) {}

        public function actingAs(?User $user): self
        {
            $copy = clone $this;
            $copy->actor = $user;

            return $copy;
        }

        public function sendFromMailbox(
            string $mailbox,
            string $to,
            string $subject,
            string $html,
            string $fromName = 'Gateway Door Systems',
        ): void {
            $this->record($mailbox, $to, $subject, $html, $fromName);
        }

        public function sendComposed(
            string $mailbox,
            array $to,
            string $subject,
            string $content,
            string $contentType = 'Text',
            array $cc = [],
            array $bcc = [],
            string $importance = 'normal',
            array $attachments = [],
            ?string $fromName = null,
        ): void {
            $from = strtolower(trim((string) ($this->actor?->microsoft_mailbox ?: $mailbox)));
            $this->record($from, (string) ($to[0] ?? ''), $subject, $content, (string) $fromName);
        }

        private function record(string $from, string $to, string $subject, string $html, string $fromName = ''): void
        {
            $this->sent->messages[] = [
                'from' => $from,
                'fromName' => $fromName,
                'to' => $to,
                'subject' => $subject,
                'html' => $html,
            ];
        }
    });

    return $sent;
}

function mailedCode(): string
{
    return app(MicrosoftGraphMailService::class) instanceof MicrosoftGraphMailService
        ? twoFactorSent()->latestCode()
        : '';
}

function twoFactorSent(): object
{
    $graph = app(MicrosoftGraphMailService::class);

    return (new ReflectionClass($graph))->getProperty('sent')->getValue($graph);
}

function openTwoFactorChallenge(): void
{
    test()->get(route('two-factor.login'))->assertOk();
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
        ->assertSessionHas('status')
        ->assertSessionHas('smsProcess');

    expect($sender->latestCode())->toHaveLength(6)
        ->and((string) session('smsProcess'))->toContain('Send verification code was clicked.')
        ->and((string) session('smsProcess'))->toContain('The sign-in text request finished.')
        ->and((string) session('smsProcess'))->not->toContain($sender->latestCode())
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

test('a verified mobile number can become the preferred sign-in code', function () {
    $sender = twoFactorSms();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone'), ['phone' => '(570) 555-0199', 'sms_consent' => true])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('profile.two-factor.phone.confirm'), ['code' => $sender->latestCode()])
        ->assertRedirect();

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Profile/Edit')
            ->where('twoFactor.phoneVerified', true)
            ->where('twoFactor.channel', 'email'));

    $this->actingAs($user)
        ->put(route('profile.two-factor.update'), ['enabled' => true, 'channel' => 'sms'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->two_factor_channel)->toBe('sms')
        ->and(array_column(app(TwoFactorAuthentication::class)->channels($user), 'id'))->toContain('sms');

    $this->actingAs($user)
        ->get('/profile')
        ->assertInertia(fn ($page) => $page
            ->where('twoFactor.phoneVerified', true)
            ->where('twoFactor.channel', 'sms'));
});

test('the master account uses a sign-in code when it is turned on', function () {
    $sent = twoFactorSent();
    $user = User::factory()->create([
        'is_master' => true,
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    expect($sent->messages)->toBeEmpty();

    openTwoFactorChallenge();

    expect($sent->messages)->toHaveCount(1)
        ->and($sent->messages[0]['from'])->toBe('ricardo@gateway-ds.com')
        ->and($sent->messages[0]['fromName'])->toBe('GDS 2 Factor')
        ->and($sent->messages[0]['to'])->toBe($user->email)
        ->and($sent->messages[0]['subject'])->toBe('2-factor')
        ->and($sent->messages[0]['html'])->toContain('GDS 2 Factor')
        ->and($sent->messages[0]['html'])->not->toContain('Ricardo Scarpim');

    $this->post('/two-factor', ['code' => mailedCode()]);
    $this->assertAuthenticatedAs($user);
});

test('the master account signs in without a code when sign-in codes are off', function () {
    $sent = twoFactorSent();
    $user = User::factory()->create([
        'is_master' => true,
        'two_factor_enabled' => false,
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    expect($sent->messages)->toBeEmpty();
});

test('an unverified email still receives the sign-in code', function () {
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
    openTwoFactorChallenge();
    $this->post('/two-factor', ['code' => mailedCode()]);
    $this->assertAuthenticatedAs($user);
});

test('password login stays pending until the code is confirmed', function () {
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

    openTwoFactorChallenge();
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
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertDatabaseHas('user_activities', [
        'user_id' => $user->id,
        'event_type' => UserActivity::TYPE_LOGIN,
        'action' => 'started two-factor',
    ]);

    openTwoFactorChallenge();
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
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    openTwoFactorChallenge();

    foreach (range(1, 5) as $attempt) {
        $this->post('/two-factor', ['code' => '11111'.$attempt])->assertSessionHasErrors('code');
    }

    $this->post('/two-factor', ['code' => mailedCode()])->assertSessionHasErrors('code');
    $this->assertGuest();
    expect(TwoFactorChallenge::query()->first()->consumed_at)->not->toBeNull();
});

test('resend waits and then stops after too many sends', function () {
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    openTwoFactorChallenge();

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
    $sent = twoFactorSent();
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

    expect($sent->messages)->toHaveCount(1)
        ->and($sent->messages[0]['from'])->toBe((string) config('services.microsoft.mail_from'))
        ->and($sent->messages[0]['fromName'])->toBe('GDS 2 Factor')
        ->and($sent->messages[0]['to'])->toBe('codes@example.com')
        ->and($sent->messages[0]['subject'])->toBe('2-factor')
        ->and(collect($sent->messages)->pluck('to'))->not->toContain($user->email);

    $this->post('/two-factor', ['code' => mailedCode()]);
    $this->assertAuthenticatedAs($user);
});

test('the sign-in code uses the machine microsoft 365 mailbox when the account has none', function () {
    $sent = twoFactorSent();
    User::factory()->create([
        'is_master' => true,
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    expect($sent->messages)->toBeEmpty();
    openTwoFactorChallenge();

    expect($sent->messages)->toHaveCount(1)
        ->and($sent->messages[0]['from'])->toBe('ricardo@gateway-ds.com')
        ->and($sent->messages[0]['fromName'])->toBe('GDS 2 Factor')
        ->and($sent->messages[0]['to'])->toBe($user->email)
        ->and($sent->messages[0]['subject'])->toBe('2-factor');
});

test('the sign-in code can send from the dedicated 2 factor mailbox', function () {
    config(['services.microsoft.two_factor_mail_from' => '2factor@gateway-ds.com']);
    $sent = twoFactorSent();
    $user = User::factory()->create([
        'is_master' => true,
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    expect($sent->messages)->toBeEmpty();
    openTwoFactorChallenge();

    expect($sent->messages)->toHaveCount(1)
        ->and($sent->messages[0]['from'])->toBe('2factor@gateway-ds.com')
        ->and($sent->messages[0]['fromName'])->toBe('GDS 2 Factor')
        ->and($sent->messages[0]['html'])->toContain('GDS 2 Factor')
        ->and($sent->messages[0]['html'])->toContain('2factor@gateway-ds.com');
});

test('json login reports two-factor before the sign-in code is sent', function () {
    $sent = twoFactorSent();
    $user = User::factory()->create([
        'two_factor_enabled' => true,
        'two_factor_channel' => 'email',
    ]);

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk()
        ->assertJson([
            'two_factor' => true,
            'redirect' => route('two-factor.login'),
        ]);

    $this->assertGuest();
    expect($sent->messages)->toBeEmpty();

    openTwoFactorChallenge();
    expect($sent->messages)->toHaveCount(1);
});
