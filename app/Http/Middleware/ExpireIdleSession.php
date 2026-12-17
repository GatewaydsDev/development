<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ExpireIdleSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null || ! $request->hasSession()) {
            return $next($request);
        }

        $now = now()->getTimestamp();
        $user = $request->user();
        $invalidBefore = $user->sessions_invalid_before;
        $authenticatedAt = $request->session()->get('authenticated_at');

        if ($invalidBefore !== null && (! is_numeric($authenticatedAt) || (int) $authenticatedAt < $invalidBefore->getTimestamp())) {
            return $this->expire($request, 'Your session ended because the account access changed. Sign in again.');
        }

        $absoluteMinutes = max(0, (int) config('session.absolute_timeout_minutes'));
        $startedAt = $request->session()->get('session_started_at');

        if (! is_numeric($startedAt)) {
            $request->session()->put('session_started_at', $now);
        } elseif ($absoluteMinutes > 0 && ($now - (int) $startedAt) >= ($absoluteMinutes * 60)) {
            return $this->expire($request, 'Your session reached its time limit. Sign in again.');
        }

        $idleMinutes = max(0, (int) config('session.idle_timeout_minutes'));
        $last = $request->session()->get('last_activity_at');

        if ($idleMinutes > 0 && is_numeric($last) && ($now - (int) $last) >= ($idleMinutes * 60)) {
            return $this->expire($request, 'Your session expired after a period of inactivity.');
        }

        if (! is_numeric($authenticatedAt)) {
            $request->session()->put('authenticated_at', $now);
        }

        if (! $this->background($request)) {
            $request->session()->put('last_activity_at', $now);
        }

        return $next($request);
    }

    private function expire(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->with('status', $message);
    }

    private function background(Request $request): bool
    {
        return $request->is(
            'presence/ping',
            'email/unread',
            'internal-chat/unread',
            'up',
            '_debugbar',
            '_debugbar/*',
        );
    }
}
