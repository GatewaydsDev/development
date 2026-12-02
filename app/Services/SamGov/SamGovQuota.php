<?php

namespace App\Services\SamGov;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SamGovQuota
{
    public const MESSAGE = 'Daily API request limit was reached. Try again later. Message throttled out.';

    private const CACHE_KEY = 'sam_gov.daily_quota';

    public function remember(): void
    {
        Cache::put(self::CACHE_KEY, [
            'message' => self::MESSAGE,
            'recorded_at' => now()->toIso8601String(),
        ], now()->addDay());
    }

    /**
     * @return array{exhausted: bool, message: string|null, recorded_at: string|null}
     */
    public function status(): array
    {
        $stored = Cache::get(self::CACHE_KEY);

        if (! is_array($stored) || ! is_string($stored['recorded_at'] ?? null)) {
            return $this->clear();
        }

        try {
            $recordedAt = Carbon::parse($stored['recorded_at']);
        } catch (Throwable) {
            Cache::forget(self::CACHE_KEY);

            return $this->clear();
        }

        if ($recordedAt->lte(now()->subDay())) {
            Cache::forget(self::CACHE_KEY);

            return $this->clear();
        }

        $message = is_string($stored['message'] ?? null) && $stored['message'] !== ''
            ? $stored['message']
            : self::MESSAGE;

        return [
            'exhausted' => true,
            'message' => $message,
            'recorded_at' => $recordedAt->toIso8601String(),
        ];
    }

    /**
     * @return array{exhausted: false, message: null, recorded_at: null}
     */
    private function clear(): array
    {
        return [
            'exhausted' => false,
            'message' => null,
            'recorded_at' => null,
        ];
    }
}
