<?php

namespace App\Support;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\PasswordResetChallenge;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PasswordResetPhone
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public function __construct(
        private SmsSender $sms,
        private PasswordResetTokens $tokens,
        private PasswordResetGuard $guard,
    ) {}

    public function required(User $user): bool
    {
        return $this->e164($user) !== null;
    }

    public function e164(User $user): ?string
    {
        if ($user->phone_verified_at !== null) {
            $verified = PhoneNumber::e164($user->two_factor_phone);

            if ($verified !== null) {
                return $verified;
            }
        }

        $user->loadMissing('phones');

        foreach ($user->phones as $phone) {
            $e164 = PhoneNumber::e164((string) $phone->phone);

            if ($e164 !== null) {
                return $e164;
            }
        }

        return null;
    }

    public function masked(User $user): string
    {
        return PhoneNumber::mask($this->e164($user));
    }

    /**
     * @return array{masked: string, resendIn: int}|null
     */
    public function begin(User $user, string $plainToken, Request $request): ?array
    {
        if (! $this->required($user) || ! Schema::hasTable('password_reset_challenges')) {
            return null;
        }

        $challenge = $this->openChallenge($user, $plainToken);

        if ($challenge === null || $this->resendIn($challenge) === 0) {
            $this->send($user, $plainToken, $request);
            $challenge = $this->openChallenge($user, $plainToken);
        }

        return [
            'masked' => $this->masked($user),
            'resendIn' => $challenge instanceof PasswordResetChallenge ? $this->resendIn($challenge) : self::RESEND_SECONDS,
        ];
    }

    public function send(User $user, string $plainToken, Request $request): void
    {
        $phone = $this->e164($user);

        if ($phone === null) {
            return;
        }

        $existing = $this->openChallenge($user, $plainToken);

        if ($existing instanceof PasswordResetChallenge && $this->resendIn($existing) > 0) {
            throw ValidationException::withMessages([
                'code' => 'Wait '.$this->resendIn($existing).' seconds before sending another code.',
            ]);
        }

        $code = (string) random_int(100000, 999999);

        PasswordResetChallenge::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update([
                'consumed_at' => now(),
                'expires_at' => now(),
            ]);

        PasswordResetChallenge::query()->create([
            'user_id' => $user->id,
            'token_hash' => $this->tokens->hash($plainToken),
            'code_hash' => $this->hash($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
            'sent_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        try {
            $this->sms->send($phone, $this->smsBody($code), true);
        } catch (TwoFactorDeliveryException $exception) {
            throw ValidationException::withMessages([
                'code' => $exception->getMessage(),
            ]);
        }
    }

    public function verify(User $user, string $plainToken, string $code, Request $request): void
    {
        if (! $this->required($user)) {
            return;
        }

        if ($this->guard->tooManyCodeAttempts($request->ip(), (int) $user->id)) {
            throw ValidationException::withMessages([
                'code' => 'Too many incorrect codes. Request a new reset link.',
            ]);
        }

        $challenge = $this->openChallenge($user, $plainToken);
        $digits = preg_replace('/\D+/', '', $code) ?? '';

        if (! $challenge instanceof PasswordResetChallenge) {
            $this->guard->hitCodeAttempt($request->ip(), (int) $user->id);

            throw ValidationException::withMessages([
                'code' => 'That code expired. Request a new reset link.',
            ]);
        }

        if (! hash_equals($challenge->code_hash, $this->hash($digits))) {
            $challenge->increment('attempts');
            $challenge->refresh();
            $this->guard->hitCodeAttempt($request->ip(), (int) $user->id);

            if ($challenge->attempts >= self::MAX_ATTEMPTS) {
                $challenge->forceFill([
                    'consumed_at' => now(),
                    'expires_at' => now(),
                ])->save();

                throw ValidationException::withMessages([
                    'code' => 'Too many incorrect codes. Request a new reset link.',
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
    }

    public function resendIn(PasswordResetChallenge $challenge): int
    {
        if ($challenge->sent_at === null) {
            return 0;
        }

        $elapsed = abs(now()->getTimestamp() - $challenge->sent_at->getTimestamp());

        return max(0, self::RESEND_SECONDS - $elapsed);
    }

    private function openChallenge(User $user, string $plainToken): ?PasswordResetChallenge
    {
        $challenge = PasswordResetChallenge::query()
            ->where('user_id', $user->id)
            ->where('token_hash', $this->tokens->hash($plainToken))
            ->latest('id')
            ->first();

        return $challenge instanceof PasswordResetChallenge && $challenge->isOpen() ? $challenge : null;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function smsBody(string $code): string
    {
        return 'Gateway Door Systems LLC password reset code: '.$code.'. It expires in 10 minutes. Reply STOP to opt out, HELP for help.';
    }
}
