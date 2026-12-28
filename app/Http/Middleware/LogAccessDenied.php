<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserActivity;
use App\Services\UserActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogAccessDenied
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($response->getStatusCode() !== 403 || $request->is('_debugbar', '_debugbar/*', 'livewire/*')) {
            return;
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return;
        }

        app(UserActivityLogger::class)->log(
            user: $user,
            eventType: UserActivity::TYPE_ACCESS_DENIED,
            action: 'permission denied',
            description: "{$user->name} was denied {$request->path()}.",
            request: $request,
            metadata: [
                'route' => $request->route()?->getName(),
            ],
            pageName: 'Access denied',
        );
    }
}
