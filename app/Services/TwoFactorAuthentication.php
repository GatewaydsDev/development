<?php

namespace App\Services;

use App\Exceptions\TwoFactorDeliveryException;
use App\Mail\TwoFactorCodeMail;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use App\Services\Sms\SmsSender;
use App\Support\MicrosoftAccountMail;
use App\Support\PhoneNumber;
use App\Support\SmsSendTrace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class TwoFactorAuthentication
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public function __construct(private SmsSender $sms) {}

    public function ready(): bool
    {
        return Schema::hasTable('two_factor_challenges')
            && Schema::hasColumn('users', 'two_factor_enabled');
    }

    public function skipped(User $user): bool
    {
        return $user->isMaster();
    }

    public function requires(User $user): bool
    {
        return $this->ready()
            && $user->two_factor_enabled
            && $this->channels($user) !== [];
    }

    public function enrollmentRequired(User $user): bool
    {
        if ($this->skipped($user) || ! config('auth.privileged_two_factor') || ! $this->ready()) {
            return false;
        }

        return $user->isSuperAdmin() || $user->hasUserLevel(UserLevel::ADMINISTRATOR);
    }

    public function mustEnroll(User $user): bool
    {
        return $this->enrollmentRequired($user) && ! $user->two_factor_enabled;
    }

    /**
     * @return list<array{id: string, label: string, masked: string}>
     */
    public function channels(User $user): array
    {
        $channels = [];

        if ($user->phone_verified_at !== null && PhoneNumber::usE164($user->two_factor_phone) !== null) {
            $channels[] = [
                'id' => 'sms',
                'label' => 'Text message',
                'masked' => PhoneNumber::mask($user->two_factor_phone),
            ];
        }

        $email = $this->emailAddress($user);

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $channels[] = [
                'id' => 'email',
                'label' => 'Email',
                'masked' => PhoneNumber::maskEmail($email),
            ];
        }

        return $channels;
    }

    public function begin(User $user, ?string $ip, bool $send = true): TwoFactorChallenge
    {
        $channel = $this->defaultChannel($user);
        $challenge = new TwoFactorChallenge([
            'user_id' => $user->id,
            'channel' => $channel,
            'code_hash' => hash('sha256', 'pending'),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
            'sent_at' => now()->subMinutes(2),
            'ip_address' => $ip,
        ]);
        $challenge->save();

        if ($send) {
            $this->send($challenge, $channel, true);

            return $challenge->fresh();
        }

        return $challenge;
    }

    public function sendIfPending(TwoFactorChallenge $challenge): void
    {
        if ($challenge->code_hash !== hash('sha256', 'pending')) {
            return;
        }

        $this->send($challenge, (string) $challenge->channel, true);
    }

    public function send(TwoFactorChallenge $challenge, string $channel, bool $initial = false): void
    {
        $challenge->loadMissing('user');
        $user = $challenge->user;

        if (! $user instanceof User || ! $challenge->isOpen()) {
            throw ValidationException::withMessages([
                'code' => 'This sign-in code expired. Sign in again to get a new one.',
            ]);
        }

        if (! $this->channelAvailable($user, $channel)) {
            throw ValidationException::withMessages([
                'channel' => $channel === 'sms'
                    ? 'Text messages need a verified mobile number.'
                    : 'Email codes need an account email address.',
            ]);
        }

        $this->ensureSendIsAllowed($user, $challenge, $channel, $initial);

        $code = (string) random_int(100000, 999999);
        $challenge->forceFill([
            'channel' => $channel,
            'code_hash' => $this->hash($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
            'sent_at' => now(),
        ])->save();

        $this->deliver($user, $channel, $code);
    }

    public function verify(TwoFactorChallenge $challenge, string $code): bool
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';

        if (! $challenge->isOpen()) {
            throw ValidationException::withMessages([
                'code' => 'This sign-in code expired. Sign in again to get a new one.',
            ]);
        }

        if (! hash_equals($challenge->code_hash, $this->hash($code))) {
            $challenge->increment('attempts');
            $challenge->refresh();

            if ($challenge->user instanceof User) {
                app(UserActivityLogger::class)->log(
                    user: $challenge->user,
                    eventType: UserActivity::TYPE_LOGIN,
                    action: 'failed two-factor',
                    description: 'Incorrect sign-in code.',
                    metadata: [
                        'email' => $challenge->user->email,
                        'identifier' => $challenge->user->email,
                        'channel' => $challenge->channel,
                        'attempts' => $challenge->attempts,
                    ],
                );
            }

            if ($challenge->attempts >= self::MAX_ATTEMPTS) {
                $challenge->forceFill([
                    'consumed_at' => now(),
                    'expires_at' => now(),
                ])->save();

                throw ValidationException::withMessages([
                    'code' => 'Too many incorrect codes. Sign in again to get a new one.',
                ]);
            }

            $left = self::MAX_ATTEMPTS - $challenge->attempts;

            throw ValidationException::withMessages([
                'code' => 'That code is not correct. '.$left.($left === 1 ? ' attempt' : ' attempts').' left.',
            ]);
        }

        $challenge->forceFill([
            'consumed_at' => now(),
            'code_hash' => $this->hash('used'),
        ])->save();

        return true;
    }

    public function findOpen(string $uuid): ?TwoFactorChallenge
    {
        $challenge = TwoFactorChallenge::query()->where('uuid', $uuid)->first();

        return $challenge instanceof TwoFactorChallenge && $challenge->isOpen() ? $challenge : null;
    }

    public function resendIn(TwoFactorChallenge $challenge): int
    {
        if ($challenge->sent_at === null) {
            return 0;
        }

        $elapsed = abs(now()->getTimestamp() - $challenge->sent_at->getTimestamp());

        return max(0, self::RESEND_SECONDS - $elapsed);
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(TwoFactorChallenge $challenge): array
    {
        $challenge->loadMissing('user');
        $channels = $challenge->user instanceof User ? $this->channels($challenge->user) : [];

        return [
            'channels' => $channels,
            'channel' => $challenge->channel,
            'masked' => collect($channels)->firstWhere('id', $challenge->channel)['masked'] ?? '',
            'resendIn' => $this->resendIn($challenge),
        ];
    }

    public function requestPhoneCode(User $user, string $phone): void
    {
        $trace = app(SmsSendTrace::class);
        $trace->add('Checking the mobile number for a sign-in text.');
        $e164 = PhoneNumber::usE164($phone);

        if ($e164 === null) {
            $trace->add('The mobile number is not a valid US number.');
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid mobile number, including the area code.',
            ]);
        }

        $key = $this->phoneKey($user);

        if (RateLimiter::tooManyAttempts($key.':send', 5)) {
            $trace->add('Too many text messages were requested, so Twilio was not contacted.');
            throw ValidationException::withMessages([
                'phone' => 'Too many text messages were requested. Try again in a few minutes.',
            ]);
        }

        $existing = Cache::get($key);
        $sentAt = is_array($existing) ? (int) ($existing['sent_at'] ?? 0) : 0;

        if ($sentAt > 0 && (time() - $sentAt) < self::RESEND_SECONDS && ($existing['phone'] ?? '') === $e164) {
            $trace->add('A code was already sent less than a minute ago, so Twilio was not contacted.');
            throw ValidationException::withMessages([
                'phone' => 'Wait a minute before sending another code.',
            ]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($key, [
            'phone' => $e164,
            'hash' => $this->hash($code),
            'sent_at' => time(),
            'attempts' => 0,
        ], now()->addMinutes(self::TTL_MINUTES));
        RateLimiter::hit($key.':send', 600);
        $trace->add('A one-time code was created. The code itself is not shown in this log.');
        $this->sms->send($e164, $this->smsBody($code), true);
        $trace->add('The sign-in text request finished.');
    }

    public function confirmPhone(User $user, string $code): void
    {
        $pending = Cache::get($this->phoneKey($user));

        if (! is_array($pending) || ! isset($pending['hash'], $pending['phone'])) {
            throw ValidationException::withMessages([
                'code' => 'That code expired. Send a new one.',
            ]);
        }

        $attempts = (int) ($pending['attempts'] ?? 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::forget($this->phoneKey($user));

            throw ValidationException::withMessages([
                'code' => 'Too many incorrect codes. Send a new one.',
            ]);
        }

        $digits = preg_replace('/\D+/', '', $code) ?? '';

        if (! hash_equals((string) $pending['hash'], $this->hash($digits))) {
            $pending['attempts'] = $attempts + 1;
            Cache::put($this->phoneKey($user), $pending, now()->addMinutes(self::TTL_MINUTES));

            throw ValidationException::withMessages([
                'code' => 'That code is not correct.',
            ]);
        }

        $user->forceFill([
            'two_factor_phone' => $pending['phone'],
            'phone_verified_at' => now(),
        ])->save();
        Cache::forget($this->phoneKey($user));
    }

    public function save(User $user, bool $enabled, ?string $channel): void
    {
        if (! $enabled) {
            if ($this->enrollmentRequired($user)) {
                throw ValidationException::withMessages([
                    'enabled' => 'Super Admin and Administrator accounts keep sign-in codes on.',
                ]);
            }

            $user->forceFill([
                'two_factor_enabled' => false,
                'two_factor_channel' => null,
            ])->save();

            return;
        }

        if (! $this->channelAvailable($user, (string) $channel)) {
            throw ValidationException::withMessages([
                'channel' => 'Choose a verified text number or email before turning this on.',
            ]);
        }

        $user->forceFill([
            'two_factor_enabled' => true,
            'two_factor_channel' => $channel,
        ])->save();
    }

    public function emailAddress(User $user): string
    {
        $user->loadMissing('emails');

        $selected = $user->emails
            ->first(fn ($email): bool => (bool) $email->is_two_factor && filter_var($email->email, FILTER_VALIDATE_EMAIL));

        if ($selected !== null) {
            return strtolower(trim((string) $selected->email));
        }

        return strtolower(trim((string) $user->email));
    }

    private function defaultChannel(User $user): string
    {
        $ids = array_column($this->channels($user), 'id');
        $preferred = (string) $user->two_factor_channel;

        if (in_array($preferred, $ids, true)) {
            return $preferred;
        }

        return $ids[0] ?? 'email';
    }

    private function channelAvailable(User $user, string $channel): bool
    {
        return in_array($channel, array_column($this->channels($user), 'id'), true);
    }

    private function ensureSendIsAllowed(User $user, TwoFactorChallenge $challenge, string $channel, bool $initial): void
    {
        $limitKey = 'two-factor-send:'.$user->id;

        $ipKey = 'two-factor-send-ip:'.(request()->ip() ?? 'unknown');
        $phoneKey = 'two-factor-send-phone:'.(PhoneNumber::usE164($user->two_factor_phone) ?? 'none');

        if (RateLimiter::tooManyAttempts($limitKey, 5) || RateLimiter::tooManyAttempts($ipKey, 5) || ($channel === 'sms' && RateLimiter::tooManyAttempts($phoneKey, 5))) {
            throw ValidationException::withMessages([
                'channel' => 'Too many codes were sent. Wait a few minutes and try again.',
            ]);
        }

        if (! $initial && $challenge->channel === $channel && $this->resendIn($challenge) > 0) {
            throw ValidationException::withMessages([
                'channel' => 'Wait '.$this->resendIn($challenge).' seconds before sending another code.',
            ]);
        }

        RateLimiter::hit($limitKey, 600);
        RateLimiter::hit($ipKey, 600);

        if ($channel === 'sms') {
            RateLimiter::hit($phoneKey, 600);
        }
    }

    private function deliver(User $user, string $channel, string $code): void
    {
        if ($channel === 'sms') {
            $this->sms->send((string) PhoneNumber::usE164($user->two_factor_phone), $this->smsBody($code), true);

            return;
        }

        try {
            $sender = MicrosoftAccountMail::sender($user);
            $fromMailbox = MicrosoftAccountMail::twoFactorMailbox();
            $mail = new TwoFactorCodeMail($code, $fromMailbox !== '' ? $fromMailbox : $sender['mailbox']);

            MicrosoftAccountMail::sendHtml(
                $this->emailAddress($user),
                $mail->envelope()->subject,
                $mail->render(),
                $user,
                MicrosoftAccountMail::twoFactorFromName(),
                $fromMailbox !== '' ? $fromMailbox : null,
            );
        } catch (TwoFactorDeliveryException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new TwoFactorDeliveryException('The email could not be sent. Try a text message, or try again in a moment.');
        }
    }

    private function smsBody(string $code): string
    {
        return 'Gateway Door Systems LLC sign-in code: '.$code.'. It expires in 10 minutes. Reply STOP to opt out, HELP for help.';
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function phoneKey(User $user): string
    {
        return 'two-factor-phone:'.$user->id;
    }
}
