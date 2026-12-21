<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PasswordResetAudit;
use App\Support\PasswordResetCompletion;
use App\Support\PasswordResetGuard;
use App\Support\PasswordResetPhone;
use App\Support\PasswordResetRules;
use App\Support\PasswordResetTokens;
use App\Support\SystemUseNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    public function create(
        Request $request,
        PasswordResetTokens $tokens,
        PasswordResetPhone $phone,
        PasswordResetGuard $guard,
        PasswordResetAudit $audit,
    ): Response {
        $email = strtolower(trim((string) $request->query('email')));
        $token = (string) $request->route('token');

        if ($guard->tooManyTokenAttempts($request->ip())) {
            $audit->record(null, $request, 'opened password reset link', 'rate limited', ['email' => $email]);

            return Inertia::render('Auth/ResetLinkInvalid');
        }

        $guard->hitTokenAttempt($request->ip());
        $user = $tokens->userFor($email, $token);

        if (! $user instanceof User) {
            $audit->record(null, $request, 'opened password reset link', 'rejected', ['email' => $email]);

            return Inertia::render('Auth/ResetLinkInvalid');
        }

        $audit->record($user, $request, 'opened password reset link', 'accepted', ['email' => $user->email]);

        $challenge = null;

        try {
            $challenge = $phone->begin($user, $token, $request);
        } catch (ValidationException $exception) {
            $audit->record($user, $request, 'sent password reset code', 'failed', ['email' => $user->email]);

            return Inertia::render('Auth/ResetPassword', [
                'email' => $user->email,
                'token' => $token,
                'phoneChallenge' => [
                    'masked' => $phone->masked($user),
                    'resendIn' => 0,
                ],
                'codeError' => $exception->errors()['code'][0] ?? 'The verification code could not be sent.',
                'securityNotice' => SystemUseNotice::text(),
            ]);
        }

        if ($challenge !== null) {
            $audit->record($user, $request, 'sent password reset code', 'sent', ['email' => $user->email]);
        }

        return Inertia::render('Auth/ResetPassword', [
            'email' => $user->email,
            'token' => $token,
            'phoneChallenge' => $challenge,
            'securityNotice' => SystemUseNotice::text(),
        ]);
    }

    public function sendCode(
        Request $request,
        PasswordResetTokens $tokens,
        PasswordResetPhone $phone,
        PasswordResetGuard $guard,
        PasswordResetAudit $audit,
    ): RedirectResponse|Response {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
        ]);

        if ($guard->tooManyTokenAttempts($request->ip())) {
            return Inertia::render('Auth/ResetLinkInvalid');
        }

        $guard->hitTokenAttempt($request->ip());
        $user = $tokens->userFor($validated['email'], $validated['token']);

        if (! $user instanceof User) {
            $audit->record(null, $request, 'resent password reset code', 'rejected', [
                'email' => $validated['email'],
            ]);

            return Inertia::render('Auth/ResetLinkInvalid');
        }

        $phone->send($user, $validated['token'], $request);
        $audit->record($user, $request, 'resent password reset code', 'sent', ['email' => $user->email]);

        return back()->with('status', 'A new verification code was sent.');
    }

    /**
     * @throws ValidationException
     */
    public function store(
        Request $request,
        PasswordResetTokens $tokens,
        PasswordResetPhone $phone,
        PasswordResetGuard $guard,
        PasswordResetAudit $audit,
        PasswordResetCompletion $completion,
    ): RedirectResponse|Response {
        $email = strtolower(trim((string) $request->input('email')));
        $token = (string) $request->input('token');

        if ($guard->tooManyTokenAttempts($request->ip())) {
            $audit->record(null, $request, 'submitted password reset', 'rate limited', ['email' => $email]);

            return Inertia::render('Auth/ResetLinkInvalid');
        }

        $guard->hitTokenAttempt($request->ip());
        $user = $tokens->userFor($email, $token);

        if (! $user instanceof User) {
            $audit->record(null, $request, 'submitted password reset', 'rejected', ['email' => $email]);

            return Inertia::render('Auth/ResetLinkInvalid');
        }

        try {
            $phone->verify($user, $token, (string) $request->input('code'), $request);
        } catch (ValidationException $exception) {
            $audit->record($user, $request, 'verified password reset code', 'failed', ['email' => $user->email]);

            throw $exception;
        }

        if ($phone->required($user)) {
            $audit->record($user, $request, 'verified password reset code', 'accepted', ['email' => $user->email]);
        }

        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => PasswordResetRules::for($user),
        ]);

        $completion->finish($user, (string) $request->input('password'), $request);

        return redirect()->route('login')->with('status', 'Your password has been reset. Sign in with the new password.');
    }
}
