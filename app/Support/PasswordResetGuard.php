<?php

namespace App\Support;

use App\Jobs\SendPasswordResetLinkJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetGuard
{
    public const GENERIC_STATUS = 'If an account matches that email address, we have sent further password reset instructions.';

    public const MAX_REQUESTS = 3;

    public const DECAY_SECONDS = 900;

    public function assertHuman(Request $request): void
    {
        if (filled($request->input('website'))) {
            return;
        }

        if (! Turnstile::passes($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'captcha' => 'Please confirm you are not a robot and try again.',
            ]);
        }

        if (! RobotChallenge::passes($request->input('challenge_token'), $request->input('challenge_answer'))) {
            throw ValidationException::withMessages([
                'captcha' => 'The robot check answer was wrong or expired. Please try again.',
            ]);
        }
    }

    public function honeypotTriggered(Request $request): bool
    {
        return filled($request->input('website'));
    }

    public function tooManyRequests(string $email, ?string $ip): bool
    {
        return RateLimiter::tooManyAttempts($this->ipKey($ip), self::MAX_REQUESTS)
            || RateLimiter::tooManyAttempts($this->emailKey($email), self::MAX_REQUESTS);
    }

    public function hitRequest(string $email, ?string $ip): void
    {
        RateLimiter::hit($this->ipKey($ip), self::DECAY_SECONDS);
        RateLimiter::hit($this->emailKey($email), self::DECAY_SECONDS);
    }

    public function tooManyTokenAttempts(?string $ip): bool
    {
        return RateLimiter::tooManyAttempts($this->tokenKey($ip), 10);
    }

    public function hitTokenAttempt(?string $ip): void
    {
        RateLimiter::hit($this->tokenKey($ip), self::DECAY_SECONDS);
    }

    public function tooManyCodeAttempts(?string $ip, int $userId): bool
    {
        return RateLimiter::tooManyAttempts($this->codeKey($ip, $userId), 5);
    }

    public function hitCodeAttempt(?string $ip, int $userId): void
    {
        RateLimiter::hit($this->codeKey($ip, $userId), self::DECAY_SECONDS);
    }

    public function dummyWork(): void
    {
        Hash::make(Str::random(32));
        hash_hmac('sha256', bin2hex(random_bytes(32)), (string) config('app.key'));
    }

    public function dispatchSend(?int $userId): void
    {
        $job = new SendPasswordResetLinkJob($userId);

        if (app()->runningUnitTests()) {
            dispatch_sync($job);

            return;
        }

        dispatch($job)->afterResponse();
    }

    private function ipKey(?string $ip): string
    {
        return 'password-reset-ip:'.($ip ?: 'unknown');
    }

    private function emailKey(string $email): string
    {
        return 'password-reset-email:'.hash('sha256', strtolower(trim($email)));
    }

    private function tokenKey(?string $ip): string
    {
        return 'password-reset-token:'.($ip ?: 'unknown');
    }

    private function codeKey(?string $ip, int $userId): string
    {
        return 'password-reset-code:'.$userId.':'.($ip ?: 'unknown');
    }
}
