<?php

require_once __DIR__.'/../scripts/patch-php85-mysql-ssl.php';
require_once __DIR__.'/../scripts/patch-php86-session-handlers.php';
require_once __DIR__.'/../scripts/patch-php86-spl-object-hash.php';

patchPhp85MysqlSslCa(dirname(__DIR__));
patchPhp86SessionHandlers(dirname(__DIR__));
patchPhp86SplObjectHashes(dirname(__DIR__));

use App\Http\Middleware\ApplyAccessContext;
use App\Http\Middleware\AuthorizeDatabaseManager;
use App\Http\Middleware\ExpireIdleSession;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAccessDenied;
use App\Http\Middleware\LogUserPageAccess;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\RecoverMissingDatabase;
use App\Http\Middleware\RedirectPublicTrailingSlash;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackPresence;
use App\Support\ApplicationDatabase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('user-activities:archive')->daily();
        $schedule->command('security:audit')->weekly()->withoutOverlapping();
        $schedule->command('security:prune-temporary-files')->daily()->withoutOverlapping();
        $schedule->command('mail:deliver-notifications')->everyMinute()->withoutOverlapping();
        $schedule->command('project-control:deliver-reminders')->everyMinute()->withoutOverlapping();
        $schedule->command('contact-directory:deliver-follow-up-reminders')->everyMinute()->withoutOverlapping();
        $schedule->command('payments:charge-due-terms')
            ->dailyAt('07:00')
            ->timezone('America/New_York')
            ->withoutOverlapping();
        $schedule->command('samgov:sync-daily')
            ->dailyAt('06:00')
            ->timezone('America/New_York')
            ->withoutOverlapping()
            ->when(fn (): bool => trim((string) config('services.sam_gov.api_key')) !== '');
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->preventRequestsDuringMaintenance(except: [
            'api/app-version',
        ]);
        $middleware->encryptCookies(except: [
            ApplicationDatabase::RECOVERY_COOKIE,
        ]);
        $middleware->validateCsrfTokens(except: [
            'authorize-net/webhook',
            'webhooks/twilio',
        ]);
        // Layout text, table cells, and imported paragraphs must round-trip exactly.
        $middleware->trimStrings(except: [
            fn (Request $request): bool => $request->exists('elements') || $request->exists('layout_elements'),
        ]);

        $middleware->web(prepend: [
            ForceHttps::class,
            RedirectPublicTrailingSlash::class,
            RecoverMissingDatabase::class,
        ]);

        $middleware->web(append: [
            SecurityHeaders::class,
            ApplyAccessContext::class,
            ExpireIdleSession::class,
            LogAccessDenied::class,
            LogUserPageAccess::class,
            TrackPresence::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(prepend: [
            ForceHttps::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        $middleware->api(append: [
            SecurityHeaders::class,
            ApplyAccessContext::class,
            LogAccessDenied::class,
            TrackPresence::class,
            'throttle:api',
        ]);

        $middleware->alias([
            'prevent-back-history' => PreventBackHistory::class,
            'database-manager' => AuthorizeDatabaseManager::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! ApplicationDatabase::causedByMissingDatabase($exception)) {
                return null;
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'The application database is not available.'], 503);
            }

            if ($request->is('administration/database', 'administration/database/*')) {
                $message = 'The application database is not available yet. Create it from this screen, then try the connection again.';

                if ($request->header('X-Database-Stream') === '1' || $request->expectsJson()) {
                    return response()->json([
                        'message' => $message,
                        'errors' => ['database' => [$message]],
                    ], 422);
                }

                return back()->withErrors(['database' => $message]);
            }

            if (! ApplicationDatabase::localRequest($request)) {
                return response('The application database is not available.', 503);
            }

            return redirect()->route('admin.database.edit');
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() === 419) {
                return back()->with(
                    'status',
                    'Your session expired for security. Please sign in again.'
                );
            }

            if ($response->getStatusCode() === 429 && $request->routeIs('mailbox.send')) {
                return back()->withErrors([
                    'body' => 'Too many messages were sent in a short time. Wait a minute and try again.',
                ]);
            }

            if ($response->getStatusCode() === 429 && $request->is('login') && $request->isMethod('POST')) {
                $seconds = max(1, (int) $response->headers->get('Retry-After', 60));
                $alert = [
                    'type' => 'cooldown',
                    'attempt' => 0,
                    'max' => 0,
                    'left' => 0,
                    'emailed' => false,
                    'seconds' => $seconds,
                ];

                if ($request->expectsJson()) {
                    session()->flash('login_alert', $alert);

                    return response()->json([
                        'message' => 'Sign-in is paused for a moment.',
                        'errors' => [
                            'email' => ['Sign-in is paused for a moment.'],
                        ],
                        'retry_after' => $seconds,
                    ], 429)->withHeaders([
                        'Retry-After' => (string) $seconds,
                    ]);
                }

                return back()->withErrors([
                    'email' => 'Sign-in is paused for a moment.',
                ])->with('login_alert', $alert);
            }

            $status = $response->getStatusCode();
            $showErrorPage = in_array($status, [401, 403, 404, 419, 429, 500, 503], true)
                && ($status !== 500 || ! config('app.debug'));

            if ($showErrorPage && $request->header('X-Inertia') && ! $request->expectsJson()) {
                try {
                    return Inertia::render('Error', ['status' => $status])
                        ->toResponse($request)
                        ->setStatusCode($status);
                } catch (Throwable) {
                    return $response;
                }
            }

            return $response;
        });
    })->create();
