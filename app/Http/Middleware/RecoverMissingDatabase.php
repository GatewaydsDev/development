<?php

namespace App\Http\Middleware;

use App\Support\ApplicationDatabase;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecoverMissingDatabase
{
    public function __construct(private ApplicationDatabase $databases) {}

    public function handle(Request $request, Closure $next): Response
    {
        $missing = $this->databases->missing();
        $request->attributes->set('application_database_missing', $missing);

        if (! $missing) {
            return $next($request);
        }

        config([
            'session.driver' => 'file',
            'cache.default' => 'file',
        ]);

        if (app()->resolved('cache')) {
            app('cache')->forgetDriver('database');
        }

        app()->forgetInstance('cache.store');
        app()->forgetInstance(RateLimiter::class);

        if (! ApplicationDatabase::localRequest($request)) {
            return response('The application database is not available.', 503);
        }

        $cookie = cookie(ApplicationDatabase::RECOVERY_COOKIE, '1', 120, null, null, false, true, false, 'lax');

        if (! $request->is('administration/database', 'administration/database/*')) {
            return redirect()->route('admin.database.edit')->withCookie($cookie);
        }

        cookie()->queue($cookie);

        return $next($request);
    }
}
