<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserPresenceDevice;
use App\Support\LoginDevice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class TrackPresence
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get('application_database_missing') || $request->is('api/address/autocomplete')) {
            return $next($request);
        }

        $this->restoreApplicationConnection();
        $response = $next($request);
        $this->restoreApplicationConnection();

        $guard = $request->bearerToken() ? 'sanctum' : null;
        $user = $guard ? $request->user('sanctum') : $request->user();

        if ($user instanceof User && Schema::hasTable('user_presence_devices')) {
            $device = LoginDevice::detect($request, $guard);

            UserPresenceDevice::touchFor($user, $device);

            if ($this->isStale($user) && Schema::hasColumn('users', 'last_seen_at')) {
                $user->forceFill([
                    'last_seen_at' => now(),
                    'last_seen_device' => $device,
                ])->saveQuietly();
            }
        }

        return $response;
    }

    private function restoreApplicationConnection(): void
    {
        if (DB::getDefaultConnection() === 'gateway_setup') {
            DB::setDefaultConnection((string) config('database.default'));
        }
    }

    private function isStale(User $user): bool
    {
        return $user->last_seen_at === null || $user->last_seen_at->diffInSeconds(now()) >= 30;
    }
}
