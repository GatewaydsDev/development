<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class ContactRobotCheck
{
    public const SESSION_KEY = 'contact_robot_challenge';

    /**
     * @return array{prompt: string, question: string, token: string, tiles: list<array{id: string, icon: string, label: string}>}|null
     */
    public static function sharedPayload(Request $request): ?array
    {
        if (! RobotChallenge::enabled() || ! $request->hasSession()) {
            return null;
        }

        return RobotChallenge::publicPayload(self::current($request));
    }

    /**
     * @return array{prompt: string, question: string, token: string, id: string, tiles: list<array{id: string, icon: string, label: string}>}
     */
    public static function current(Request $request): array
    {
        $stored = self::stored($request);

        if (self::usable($stored)) {
            return $stored;
        }

        $lock = Cache::lock(self::lockKey($request), 5);

        return $lock->block(3, function () use ($request): array {
            $stored = self::stored($request);

            if (self::usable($stored)) {
                return $stored;
            }

            $challenge = RobotChallenge::make();
            self::remember($request, $challenge);

            return $challenge;
        });
    }

    public static function passes(Request $request): bool
    {
        if (! Turnstile::passes($request->input('cf-turnstile-response'), $request->ip())) {
            return false;
        }

        $expectedId = null;
        $stored = self::stored($request);
        $expectedId = is_array($stored) ? ($stored['id'] ?? null) : null;

        return RobotChallenge::matches(
            is_string($request->input('challenge_token')) ? $request->input('challenge_token') : null,
            $request->input('challenge_answer'),
            is_string($expectedId) ? $expectedId : null,
        );
    }

    public static function consume(Request $request): void
    {
        if (! RobotChallenge::enabled()) {
            return;
        }

        $token = $request->input('challenge_token');
        RobotChallenge::consume(is_string($token) ? $token : null);

        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        if ($request->hasSession()) {
            Cache::forget(self::cacheKey($request));
        }
    }

    public static function failureMessage(): string
    {
        if (Turnstile::enabled()) {
            return 'Please confirm you are not a robot and try again.';
        }

        return 'The robot check was incomplete or expired. Click every matching tile and try again.';
    }

    /**
     * @return array{prompt?: string, question?: string, token?: string, id?: string, tiles?: list<array{id: string, icon: string, label: string}>}|null
     */
    private static function stored(Request $request): ?array
    {
        if ($request->hasSession()) {
            $sessionChallenge = $request->session()->get(self::SESSION_KEY);

            if (self::usable($sessionChallenge)) {
                return $sessionChallenge;
            }
        }

        if (! $request->hasSession()) {
            return null;
        }

        $cached = Cache::get(self::cacheKey($request));

        if (self::usable($cached)) {
            $request->session()->put(self::SESSION_KEY, $cached);

            return $cached;
        }

        return null;
    }

    /**
     * @param  array{prompt: string, question: string, token: string, id: string, tiles: list<array{id: string, icon: string, label: string}>}  $challenge
     */
    private static function remember(Request $request, array $challenge): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, $challenge);
        Cache::put(self::cacheKey($request), $challenge, 1800);
    }

    private static function cacheKey(Request $request): string
    {
        return 'contact-robot-challenge:'.$request->session()->getId();
    }

    private static function lockKey(Request $request): string
    {
        return 'contact-robot-challenge-lock:'.$request->session()->getId();
    }

    private static function usable(mixed $stored): bool
    {
        if (! is_array($stored) || ! is_string($stored['token'] ?? null) || $stored['token'] === '') {
            return false;
        }

        try {
            $data = json_decode(Crypt::decryptString($stored['token']), true);
        } catch (DecryptException) {
            return false;
        }

        $age = now()->getTimestamp() - (int) ($data['at'] ?? 0);
        $id = (string) ($data['id'] ?? '');

        return $age >= 0 && $age <= 1800 && $id !== '' && ! Cache::has('robot-challenge:'.$id);
    }
}
