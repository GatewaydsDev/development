<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('up')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $vite = $this->localViteOrigins();
        $scriptSrc = ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://challenges.cloudflare.com', ...$vite['http']];
        $styleSrc = ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com', ...$vite['http']];
        $fontSrc = ["'self'", 'data:', 'https://fonts.gstatic.com', ...$vite['http']];
        $connectSrc = [
            "'self'",
            'https://login.microsoftonline.com',
            'https://graph.microsoft.com',
            'https://api.sam.gov',
            'https://challenges.cloudflare.com',
            'wss:',
            ...$vite['http'],
            ...$vite['ws'],
        ];

        $response->headers->set('Content-Security-Policy-Report-Only', implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "img-src 'self' data: blob:",
            'font-src '.implode(' ', $fontSrc),
            'style-src '.implode(' ', $styleSrc),
            'script-src '.implode(' ', $scriptSrc),
            'connect-src '.implode(' ', $connectSrc),
            "frame-src 'self' https://challenges.cloudflare.com",
        ]));

        return $response;
    }

    /**
     * @return array{http: list<string>, ws: list<string>}
     */
    private function localViteOrigins(): array
    {
        if (! app()->environment('local')) {
            return ['http' => [], 'ws' => []];
        }

        $origins = [
            'http://127.0.0.1:5173',
            'http://localhost:5173',
            'http://[::1]:5173',
        ];
        $hot = public_path('hot');

        if (is_file($hot)) {
            $url = trim((string) file_get_contents($hot));
            $parts = parse_url($url);

            if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
                $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
                $origins[] = $origin;
            }
        }

        $http = array_values(array_unique($origins));
        $ws = array_map(
            fn (string $origin): string => preg_replace('#^http#', 'ws', $origin) ?? $origin,
            $http,
        );

        return ['http' => $http, 'ws' => $ws];
    }
}
