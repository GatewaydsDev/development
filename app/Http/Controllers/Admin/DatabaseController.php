<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Database\DatabaseSetup;
use App\Services\Database\GatewayDatabase;
use App\Support\ApplicationDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DatabaseController extends Controller
{
    public function edit(Request $request, DatabaseSetup $setup): Response
    {
        $this->authorizeAdmin($request);

        return Inertia::render('Admin/Database/Edit', [
            ...$setup->screen(),
            'report' => session('database_report', []),
            'status' => session('success'),
            'recovery' => $request->user() === null,
            'databaseMissing' => (bool) $request->attributes->get('application_database_missing'),
        ]);
    }

    public function test(Request $request, DatabaseSetup $setup, GatewayDatabase $databases): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $input = $this->keep($request, $setup);

        try {
            $message = $setup->test($setup->settings($input));
        } catch (Throwable $exception) {
            return $this->fail($databases, $exception, (string) $request->input('password'));
        }

        return back()->with('success', $message);
    }

    public function prepare(Request $request, DatabaseSetup $setup, GatewayDatabase $databases): RedirectResponse|StreamedResponse
    {
        $this->authorizeAdmin($request);
        $clean = $request->boolean('clean');

        if ($refusal = $this->refusal($request)) {
            return $refusal;
        }

        $settings = $setup->settings($this->keep($request, $setup));
        $replace = $this->confirmedReplace($request) || $this->confirmedOverwrite($request);
        $overwrite = $this->confirmedOverwrite($request);
        $this->record($request, $setup, $settings, 'prepared the application database');

        if ($this->streams($request)) {
            return $this->stream($databases, (string) $request->input('password'), function (callable $report) use ($setup, $request, $settings, $clean, $replace, $overwrite): void {
                $setup->prepare($settings, $request->boolean('copy'), $replace, $report, $clean, $overwrite);
            });
        }

        try {
            $lines = $setup->prepare($settings, $request->boolean('copy'), $replace, null, $clean, $overwrite);
        } catch (Throwable $exception) {
            return $this->fail($databases, $exception, (string) $request->input('password'));
        }

        return back()->with('success', 'The database is ready.')->with('database_report', $lines);
    }

    public function use(Request $request, DatabaseSetup $setup, GatewayDatabase $databases): RedirectResponse|StreamedResponse
    {
        $this->authorizeAdmin($request);

        if ($refusal = $this->refusal($request)) {
            return $refusal;
        }

        $settings = $setup->settings($this->keep($request, $setup));
        $user = $request->user();
        $replace = $this->confirmedReplace($request) || $this->confirmedOverwrite($request);
        $overwrite = $this->confirmedOverwrite($request);
        $this->record($request, $setup, $settings, 'switched the application database');

        if ($this->streams($request)) {
            return $this->stream($databases, (string) $request->input('password'), function (callable $report) use ($setup, $request, $settings, $user, $replace, $overwrite): void {
                $setup->use($settings, $user, $request->boolean('copy'), $replace, $report, $overwrite);
            });
        }

        try {
            $lines = $setup->use($settings, $user, $request->boolean('copy'), $replace, null, $overwrite);
        } catch (Throwable $exception) {
            return $this->fail($databases, $exception, (string) $request->input('password'));
        }

        return redirect()->route('admin.database.enter');
    }

    public function preview(Request $request, DatabaseSetup $setup, GatewayDatabase $databases): RedirectResponse
    {
        $this->authorizeAdmin($request);

        try {
            $lines = $setup->preview(
                $setup->settings($this->keep($request, $setup)),
                $request->boolean('copy'),
                $request->boolean('replace'),
                $request->boolean('clean'),
                $request->boolean('overwrite_protected'),
            );
        } catch (Throwable $exception) {
            return $this->fail($databases, $exception, (string) $request->input('password'));
        }

        return back()->with('database_report', $lines);
    }

    public function enter(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $user = $request->user();

        if (! $user instanceof User) {
            $email = strtolower(User::PRIVATE_ACCOUNT_EMAIL);
            $user = User::query()
                ->where(function ($query) use ($email): void {
                    $query->whereRaw('LOWER(email) = ?', [$email])
                        ->orWhere('is_master', true);
                })
                ->orderByRaw('CASE WHEN LOWER(email) = ? THEN 0 ELSE 1 END', [$email])
                ->first();

            if (! $user instanceof User || ! $user->canManageDatabase()) {
                return redirect()->route('login');
            }

            Auth::login($user);
            $request->session()->regenerate();
        }

        cookie()->queue(cookie()->forget(ApplicationDatabase::RECOVERY_COOKIE));

        $home = ! $user->hasPermission('view-dashboard') && $user->hasPermission('view-client-portal')
            ? route('portal.index')
            : route('dashboard');

        return redirect()->to($home);
    }

    private function authorizeAdmin(Request $request): void
    {
        if ($request->attributes->get('application_database_missing')
            || ($request->cookie(ApplicationDatabase::RECOVERY_COOKIE) === '1' && ApplicationDatabase::localRequest($request))) {
            return;
        }

        abort_unless($request->user()?->canManageDatabase(), 403);
    }

    /**
     * @return array{driver: string, host: string, port: string, database: string, username: string, password: string}
     */
    private function keep(Request $request, DatabaseSetup $setup): array
    {
        $input = $this->input($request);
        $setup->keep($input);

        return $input;
    }

    /**
     * @return array{driver: string, host: string, port: string, database: string, username: string, password: string}
     */
    private function input(Request $request): array
    {
        $validated = $request->validate([
            'driver' => ['required', 'in:mysql,pgsql'],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'string', 'max:5'],
            'database' => ['required', 'string', 'max:64'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        return [
            'driver' => $validated['driver'],
            'host' => $validated['host'],
            'port' => $validated['port'],
            'database' => $validated['database'],
            'username' => $validated['username'],
            'password' => (string) ($validated['password'] ?? ''),
        ];
    }

    private function changesExistingRows(Request $request): bool
    {
        return $request->boolean('clean') || $request->boolean('replace') || $request->boolean('overwrite_protected');
    }

    private function confirmedReplace(Request $request): bool
    {
        return strtoupper(trim((string) $request->input('confirmation'))) === 'REPLACE';
    }

    private function confirmedOverwrite(Request $request): bool
    {
        return strtoupper(trim((string) $request->input('confirmation'))) === 'OVERWRITE';
    }

    private function refusal(Request $request): RedirectResponse|JsonResponse|null
    {
        if ($this->changesExistingRows($request) && ! $request->boolean('backup_confirmed')) {
            return $this->fieldError($request, 'backup_confirmed', 'Confirm that a backup of this database exists before changing it.');
        }

        if ($request->boolean('clean') && $request->boolean('overwrite_protected')) {
            return $this->fieldError($request, 'confirmation', 'A clean start keeps protected tables. Uncheck clean start before using OVERWRITE.');
        }

        if ($request->boolean('overwrite_protected') && ! $this->confirmedOverwrite($request)) {
            return $this->fieldError($request, 'confirmation', 'Type OVERWRITE to replace protected tables.');
        }

        if (($request->boolean('clean') || $request->boolean('replace')) && ! $request->boolean('overwrite_protected') && ! $this->confirmedReplace($request)) {
            return $this->confirmationError($request);
        }

        return null;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    private function record(Request $request, DatabaseSetup $setup, array $settings, string $action): void
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return;
        }

        $setup->audit(
            $user,
            $settings,
            $action,
            $request->boolean('clean'),
            $request->boolean('copy'),
            $request->boolean('replace'),
            $request->boolean('overwrite_protected'),
        );
    }

    private function fieldError(Request $request, string $field, string $message): RedirectResponse|JsonResponse
    {
        if ($this->streams($request) || $request->expectsJson()) {
            return response()->json(['errors' => [$field => [$message]]], 422);
        }

        return back()->withErrors([$field => $message]);
    }

    private function streams(Request $request): bool
    {
        return $request->header('X-Database-Stream') === '1';
    }

    private function confirmationError(Request $request): RedirectResponse|JsonResponse
    {
        $message = $request->boolean('clean')
            ? 'Type REPLACE to confirm the clean start.'
            : 'Type REPLACE to copy over rows that are already saved.';

        if ($this->streams($request) || $request->expectsJson()) {
            return response()->json(['errors' => ['confirmation' => [$message]]], 422);
        }

        return back()->withErrors(['confirmation' => $message]);
    }

    /**
     * @param  callable(callable): void  $work
     */
    private function stream(GatewayDatabase $databases, string $password, callable $work): StreamedResponse
    {
        return response()->stream(function () use ($databases, $password, $work): void {
            set_time_limit(0);

            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $report = function (string $id, string $status, string $message, ?int $total = null) use ($databases, $password): void {
                $payload = [
                    'id' => $id,
                    'status' => $status,
                    'message' => $databases->hide($message, $password),
                ];

                if ($total !== null) {
                    $payload['total'] = $total;
                }

                echo json_encode($payload, JSON_UNESCAPED_UNICODE)."\n";
                flush();
            };

            echo str_repeat(' ', 2048)."\n";
            flush();

            try {
                $work($report);
                $report('finished', 'done', 'Finished');
            } catch (Throwable $exception) {
                $message = $exception instanceof InvalidArgumentException || $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : $databases->hide($exception->getMessage(), $password);

                $report('failed', 'error', $databases->hide($message, $password));
            }
        }, 200, [
            'Content-Type' => 'application/x-ndjson; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function fail(GatewayDatabase $databases, Throwable $exception, string $password): RedirectResponse
    {
        $message = $exception instanceof InvalidArgumentException || $exception instanceof RuntimeException
            ? $exception->getMessage()
            : $databases->hide($exception->getMessage(), $password);

        return back()->withErrors(['database' => $databases->hide($message, $password)]);
    }
}
