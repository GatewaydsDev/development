<?php

namespace App\Support;

use App\Models\UserActivity;
use App\Models\UserActivityArchive;
use App\Models\UserLoginLog;
use Illuminate\Support\Facades\Schema;

class AuthAttemptDetails
{
    /**
     * @return array<string, mixed>
     */
    public static function fromActivity(UserActivity|UserActivityArchive $activity): array
    {
        $metadata = is_array($activity->metadata) ? $activity->metadata : [];
        $agent = (string) ($activity->user_agent ?? '');
        $login = self::matchingLogin($activity);

        return array_filter([
            'ip_address' => $activity->ip_address,
            'operating_system' => self::operatingSystem($agent),
            'browser' => self::browser($agent),
            'device_type' => $login?->device_type ?: LoginDevice::fromUserAgent($agent),
            'user_agent' => $activity->user_agent,
            'email' => $metadata['identifier'] ?? $metadata['email'] ?? $activity->user?->email,
            'outcome' => $metadata['outcome'] ?? null,
            'reason' => $metadata['reason'] ?? null,
            'channel' => $metadata['channel'] ?? null,
            'attempts' => $metadata['attempts'] ?? null,
            'guard' => $login?->guard,
            'country' => $login?->country,
            'region' => $login?->region,
            'city' => $login?->city,
            'latitude' => $login?->latitude,
            'longitude' => $login?->longitude,
            'method' => $activity->method,
            'path' => $activity->path,
            'url' => $activity->url,
            'route_name' => $activity->route_name,
            'page_name' => $activity->page_name,
            'action' => $activity->action,
            'event_type' => $activity->event_type,
            'description' => $activity->description,
            'occurred_at' => $activity->occurred_at?->format('m/d/Y g:i A'),
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    public static function operatingSystem(?string $agent): string
    {
        $agent = (string) $agent;

        return match (true) {
            str_contains($agent, 'Windows NT 10') => 'Windows 10/11',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X'), str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad'), str_contains($agent, 'iOS') => 'iOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => $agent === '' ? 'Unknown' : 'Unknown',
        };
    }

    public static function browser(?string $agent): string
    {
        $agent = (string) $agent;

        return match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => $agent === '' ? 'Unknown' : $agent,
        };
    }

    private static function matchingLogin(UserActivity|UserActivityArchive $activity): ?UserLoginLog
    {
        if (! $activity->user_id || $activity->event_type !== UserActivity::TYPE_LOGIN || ! Schema::hasTable('user_login_logs')) {
            return null;
        }

        $occurred = $activity->occurred_at;

        if ($occurred === null) {
            return null;
        }

        return UserLoginLog::query()
            ->where('user_id', $activity->user_id)
            ->where('event', UserLoginLog::LOGIN)
            ->whereBetween('created_at', [$occurred->copy()->subMinutes(2), $occurred->copy()->addMinutes(2)])
            ->orderBy('created_at')
            ->first();
    }
}
