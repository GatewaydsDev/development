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

        $minutes = max(0, (int) config('session.idle_timeout_minutes'));
        $last = $request->session()->get('last_activity_at');
        $now = now()->getTimestamp();

        if ($minutes > 0 && is_numeric($last) && ($now - (int) $last) >= ($minutes * 60)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Your session expired after a period of inactivity.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 401);
            }

            return redirect()->route('login')->with('status', $message);
        }

        if (! $this->background($request)) {
            $request->session()->put('last_activity_at', $now);
        }

        return $next($request);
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
