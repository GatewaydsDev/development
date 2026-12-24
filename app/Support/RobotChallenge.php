<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Built-in click check, used when Cloudflare Turnstile is not configured. */
class RobotChallenge
{
    private const MIN_SECONDS = 3;

    private const MAX_SECONDS = 1800;

    private const TILE_COUNT = 16;

    /** @var array<string, string> */
    private const ICONS = [
        'door' => 'Door',
        'lock' => 'Lock',
        'key' => 'Key',
        'window' => 'Window',
        'shield' => 'Shield',
        'wrench' => 'Wrench',
        'building' => 'Building',
        'camera' => 'Camera',
        'bell' => 'Bell',
        'hammer' => 'Hammer',
        'helmet' => 'Helmet',
        'truck' => 'Truck',
        'mail' => 'Mail',
        'ruler' => 'Ruler',
        'phone' => 'Phone',
        'clipboard' => 'Clipboard',
        'light' => 'Light',
        'package' => 'Package',
        'warehouse' => 'Warehouse',
        'fingerprint' => 'Print',
    ];

    public static function enabled(): bool
    {
        return config('services.robot_challenge', true) && ! Turnstile::enabled();
    }

    /**
     * @return array{prompt: string, question: string, token: string, id: string, tiles: list<array{id: string, icon: string, label: string}>}
     */
    public static function make(): array
    {
        $icons = array_keys(self::ICONS);
        shuffle($icons);
        $target = $icons[0];
        $targetCount = random_int(3, 4);
        $decoys = array_slice($icons, 1, self::TILE_COUNT - $targetCount);
        $tiles = [];
        $answers = [];

        for ($i = 0; $i < $targetCount; $i++) {
            $id = bin2hex(random_bytes(4));
            $tiles[] = ['id' => $id, 'icon' => $target, 'label' => self::ICONS[$target]];
            $answers[] = $id;
        }

        foreach ($decoys as $icon) {
            $tiles[] = [
                'id' => bin2hex(random_bytes(4)),
                'icon' => $icon,
                'label' => self::ICONS[$icon],
            ];
        }

        shuffle($tiles);
        sort($answers);

        $id = bin2hex(random_bytes(8));
        $prompt = 'Click every '.strtolower(self::ICONS[$target]).'.';

        return [
            'prompt' => $prompt,
            'question' => $prompt,
            'token' => Crypt::encryptString(json_encode([
                'answers' => $answers,
                'at' => now()->getTimestamp(),
                'id' => $id,
            ])),
            'id' => $id,
            'tiles' => $tiles,
        ];
    }

    /**
     * @param  array{prompt?: string, question?: string, token: string, tiles?: list<array{id: string, icon: string, label: string}>}|null  $challenge
     * @return array{prompt: string, question: string, token: string, tiles: list<array{id: string, icon: string, label: string}>}|null
     */
    public static function publicPayload(?array $challenge): ?array
    {
        if (! $challenge) {
            return null;
        }

        $prompt = (string) ($challenge['prompt'] ?? $challenge['question'] ?? '');

        return [
            'prompt' => $prompt,
            'question' => $prompt,
            'token' => $challenge['token'],
            'tiles' => $challenge['tiles'] ?? [],
        ];
    }

    public static function passes(?string $token, mixed $answer, ?string $expectedId = null): bool
    {
        if (! self::enabled()) {
            return true;
        }

        $selected = self::normalizeAnswer($answer);

        if (! is_string($token) || $token === '' || $selected === []) {
            return false;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return false;
        }

        $age = now()->getTimestamp() - (int) ($data['at'] ?? 0);
        $id = (string) ($data['id'] ?? '');
        $expected = self::normalizeAnswer($data['answers'] ?? []);

        if ($age < self::MIN_SECONDS || $age > self::MAX_SECONDS || $selected !== $expected || $id === '') {
            return false;
        }

        if (is_string($expectedId) && $expectedId !== '' && ! hash_equals($expectedId, $id)) {
            return false;
        }

        if (Cache::has('robot-challenge:'.$id)) {
            return false;
        }

        // Each challenge can be used once.
        return Cache::add('robot-challenge:'.$id, 1, self::MAX_SECONDS);
    }

    public static function matches(?string $token, mixed $answer, ?string $expectedId = null): bool
    {
        if (! self::enabled()) {
            return true;
        }

        $selected = self::normalizeAnswer($answer);

        if (! is_string($token) || $token === '' || $selected === []) {
            return false;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return false;
        }

        $age = now()->getTimestamp() - (int) ($data['at'] ?? 0);
        $id = (string) ($data['id'] ?? '');
        $expected = self::normalizeAnswer($data['answers'] ?? []);

        if ($age < self::MIN_SECONDS || $age > self::MAX_SECONDS || $selected !== $expected || $id === '') {
            return false;
        }

        if (is_string($expectedId) && $expectedId !== '' && ! hash_equals($expectedId, $id)) {
            return false;
        }

        return ! Cache::has('robot-challenge:'.$id);
    }

    public static function consume(?string $token): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return false;
        }

        $id = (string) ($data['id'] ?? '');

        if ($id === '') {
            return false;
        }

        return Cache::add('robot-challenge:'.$id, 1, self::MAX_SECONDS);
    }

    /**
     * @return list<string>
     */
    public static function normalizeAnswer(mixed $answer): array
    {
        if (is_string($answer)) {
            $answer = preg_split('/[,\s]+/', trim($answer)) ?: [];
        }

        if (! is_array($answer)) {
            return [];
        }

        $ids = collect($answer)
            ->map(fn ($value): string => trim((string) $value))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $ids;
    }
}
