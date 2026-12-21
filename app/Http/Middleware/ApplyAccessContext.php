<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AccessContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyAccessContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            AccessContext::boot($user, $request);
        }

        try {
            return $next($request);
        } finally {
            AccessContext::forget($user instanceof User ? $user : null);
        }
    }
}
