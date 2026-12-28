<?php

namespace App\Http\Middleware;

use App\Services\TwoFactorAuthentication;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePrivilegedTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! app(TwoFactorAuthentication::class)->mustEnroll($user)) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();

        if ($name !== '' && (
            str_starts_with($name, 'profile.')
            || str_starts_with($name, 'verification.')
            || str_starts_with($name, 'two-factor.')
            || str_starts_with($name, 'security-quiz.')
            || in_array($name, [
                'logout',
                'password.update',
                'presence.ping',
                'permissions.revision',
                'mailbox.unread',
                'internal-chat.unread',
                'contact-directory.follow-ups.reminders.due',
                'admin.project-control.reminders.due',
            ], true)
        )) {
            return $next($request);
        }

        $message = 'Turn on sign-in codes before using the rest of the workspace.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('profile.edit')->with('status', $message);
    }
}
