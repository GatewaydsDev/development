<?php

namespace App\Http\Controllers\WebAuthn;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use App\Support\LoginLockout;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laragear\WebAuthn\Contracts\WebAuthnAuthenticatable;
use Laragear\WebAuthn\Http\Requests\AssertedRequest;
use Laragear\WebAuthn\Http\Requests\AssertionRequest;

class WebAuthnLoginController
{
    public function options(AssertionRequest $request): Responsable
    {
        return $request->toVerify();
    }

    public function login(AssertedRequest $request): Response|JsonResponse
    {
        $lockout = app(LoginLockout::class);

        $user = $request->login(
            callbacks: fn (WebAuthnAuthenticatable $user): bool => ! ($user instanceof User && $lockout->isLocked($user)),
        );

        if (! $user) {
            return response()->json([
                'message' => 'This device could not sign you in. The account may be blocked or deactivated, or the passkey was removed.',
            ], 422);
        }

        if ($user instanceof User) {
            $lockout->reset($user);
            $lockout->forgetAfterSignIn($user);
        }

        $twoFactor = app(TwoFactorAuthentication::class);

        if ($user instanceof User && ! $twoFactor->skipped($user) && $user->two_factor_enabled && $twoFactor->ready()) {
            Auth::guard('web')->logout();

            if (! $twoFactor->requires($user)) {
                return response()->json([
                    'message' => 'Sign-in codes are on for this account, but no email or verified mobile number can receive them.',
                ], 422);
            }

            try {
                $challenge = $twoFactor->begin($user, $request->ip());
            } catch (TwoFactorDeliveryException $exception) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 422);
            }

            $request->session()->put('two_factor_login', [
                'challenge' => $challenge->uuid,
                'remember' => false,
            ]);

            return response()->json([
                'redirect' => route('two-factor.login'),
            ]);
        }

        $home = $user instanceof User && ! $user->hasPermission('view-dashboard') && $user->hasPermission('view-client-portal')
            ? route('portal.index', absolute: false)
            : route('dashboard', absolute: false);

        $request->session()->forget('url.intended');

        return response()->json([
            'redirect' => $home,
        ]);
    }
}
