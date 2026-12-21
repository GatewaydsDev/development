<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PasswordResetAudit;
use App\Support\PasswordResetGuard;
use App\Support\RobotChallenge;
use App\Support\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
            'turnstileSiteKey' => Turnstile::enabled() ? Turnstile::siteKey() : null,
            'robotChallenge' => RobotChallenge::enabled() ? RobotChallenge::make() : null,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, PasswordResetGuard $guard, PasswordResetAudit $audit): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $guard->assertHuman($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
        ]);

        $email = $validated['email'];
        $generic = back()->with('status', PasswordResetGuard::GENERIC_STATUS);

        if ($guard->honeypotTriggered($request)) {
            $guard->dummyWork();
            $audit->record(null, $request, 'requested password reset', 'ignored', ['email' => $email]);

            return $generic;
        }

        if ($guard->tooManyRequests($email, $request->ip())) {
            $guard->dummyWork();
            $audit->record(null, $request, 'requested password reset', 'rate limited', ['email' => $email]);

            return $generic;
        }

        $guard->hitRequest($email, $request->ip());

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user instanceof User) {
            $guard->dummyWork();
            $guard->dispatchSend(null);
            $audit->record(null, $request, 'requested password reset', 'accepted', ['email' => $email]);

            return $generic;
        }

        $audit->record($user, $request, 'requested password reset', 'accepted', ['email' => $email]);
        $guard->dispatchSend((int) $user->id);

        return $generic;
    }
}
