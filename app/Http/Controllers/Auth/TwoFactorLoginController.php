<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\TwoFactorDeliveryException;
use App\Http\Controllers\Controller;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use App\Services\UserActivityLogger;
use App\Support\SystemUseNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorLoginController extends Controller
{
    public function create(Request $request, TwoFactorAuthentication $twoFactor): Response|RedirectResponse
    {
        $challenge = $this->challenge($request, $twoFactor);

        if (! $challenge instanceof TwoFactorChallenge) {
            return redirect()->route('login');
        }

        $challenge->loadMissing('user');

        try {
            $twoFactor->sendIfPending($challenge);
        } catch (TwoFactorDeliveryException $exception) {
            $user = $challenge->user;

            if ($user instanceof User) {
                app(UserActivityLogger::class)->logFailedLogin(
                    $user,
                    $request,
                    $exception->getMessage(),
                );
            }

            $request->session()->forget('two_factor_login');

            return redirect()->route('login')->withErrors(['email' => $exception->getMessage()]);
        }

        $challenge = $challenge->fresh() ?? $challenge;

        return Inertia::render('Auth/TwoFactor', [
            ...$twoFactor->describe($challenge),
            'status' => session('status'),
            'securityNotice' => SystemUseNotice::text(),
        ]);
    }

    public function send(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $validated = $request->validate([
            'channel' => ['required', 'in:sms,email'],
        ]);

        $challenge = $this->challenge($request, $twoFactor);

        if (! $challenge instanceof TwoFactorChallenge) {
            return redirect()->route('login');
        }

        try {
            $twoFactor->send($challenge, $validated['channel']);
        } catch (TwoFactorDeliveryException $exception) {
            throw ValidationException::withMessages([
                'channel' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'A new code is on the way.');
    }

    public function store(Request $request, TwoFactorAuthentication $twoFactor): \Symfony\Component\HttpFoundation\Response
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $challenge = $this->challenge($request, $twoFactor);

        if (! $challenge instanceof TwoFactorChallenge) {
            throw ValidationException::withMessages([
                'code' => 'This sign-in code expired. Sign in again to get a new one.',
            ]);
        }

        $twoFactor->verify($challenge, $validated['code']);
        $user = $challenge->user;

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'code' => 'This sign-in code expired. Sign in again to get a new one.',
            ]);
        }

        $remember = (bool) data_get($request->session()->get('two_factor_login'), 'remember');
        $request->session()->forget('two_factor_login');
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        $home = ! $user->hasPermission('view-dashboard') && $user->hasPermission('view-client-portal')
            ? route('portal.index', absolute: false)
            : route('dashboard', absolute: false);

        return Inertia::location($home);
    }

    private function challenge(Request $request, TwoFactorAuthentication $twoFactor): ?TwoFactorChallenge
    {
        $uuid = data_get($request->session()->get('two_factor_login'), 'challenge');

        if (! is_string($uuid) || $uuid === '') {
            return null;
        }

        return $twoFactor->findOpen($uuid);
    }
}
