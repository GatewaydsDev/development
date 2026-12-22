<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\TwoFactorDeliveryException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\TwoFactorAuthentication;
use App\Services\UserActivityLogger;
use App\Support\LoginLockout;
use App\Support\SystemUseNotice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'loginAlert' => session('login_alert'),
            'securityNotice' => SystemUseNotice::text(),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, TwoFactorAuthentication $twoFactor): HttpResponse
    {
        $request->authenticate();

        $pending = $request->pendingTwoFactorUser();

        if ($pending !== null) {
            try {
                $challenge = $twoFactor->begin($pending, $request->ip());
            } catch (TwoFactorDeliveryException $exception) {
                app(UserActivityLogger::class)->logFailedLogin(
                    $pending,
                    $request,
                    $exception->getMessage(),
                );

                return back()->withErrors(['email' => $exception->getMessage()]);
            }

            $request->session()->put('two_factor_login', [
                'challenge' => $challenge->uuid,
                'remember' => $request->boolean('remember'),
            ]);

            return redirect()->route('two-factor.login');
        }

        $request->session()->regenerate();

        $user = $request->user();
        $home = $user && ! $user->hasPermission('view-dashboard') && $user->hasPermission('view-client-portal')
            ? route('portal.index', absolute: false)
            : route('dashboard', absolute: false);

        $request->session()->forget('url.intended');

        return Inertia::location($home);
    }

    public function unlock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $validated['password'],
        ])) {
            $request->session()->forget('session_unlock_attempts');

            return response()->json(null, 204);
        }

        app(UserActivityLogger::class)->logLoginAttempt(
            $request->user(),
            $request,
            'failed unlock',
            ($request->user()?->name ?? 'A user').' entered the wrong password to unlock the session.',
        );

        $attempts = (int) $request->session()->get('session_unlock_attempts', 0) + 1;
        $remaining = LoginLockout::MAX_ATTEMPTS - $attempts;

        if ($remaining <= 0) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status', 'Too many unlock attempts. Sign in again.');

            return response()->json([
                'message' => 'Too many unlock attempts. Sign in again.',
            ], 401);
        }

        $request->session()->put('session_unlock_attempts', $attempts);

        throw ValidationException::withMessages([
            'password' => 'That password is incorrect. '.$remaining.' '.($remaining === 1 ? 'attempt' : 'attempts').' remaining.',
        ]);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        Inertia::clearHistory();

        return redirect('/');
    }
}
