<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production') || $request->isSecure() || $request->is('up')) {
            return $next($request);
        }

        $https = preg_replace('#^http://#i', 'https://', $request->fullUrl());

        return redirect()->away(is_string($https) ? $https : $request->fullUrl(), 308);
    }
}
