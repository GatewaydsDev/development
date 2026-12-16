<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ApplicationDatabase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeDatabaseManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $recovery = $request->attributes->get('application_database_missing')
            || ($request->cookie(ApplicationDatabase::RECOVERY_COOKIE) === '1' && ApplicationDatabase::localRequest($request));

        if ($recovery) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('login'));
        }

        abort_unless($user->canManageDatabase(), 403);

        return $next($request);
    }
}
