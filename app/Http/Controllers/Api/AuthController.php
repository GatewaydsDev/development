<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TwoFactorDeliveryException;
use App\Http\Controllers\Controller;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\UserPresenceDevice;
use App\Services\TwoFactorAuthentication;
use App\Services\UserActivityLogger;
use App\Support\LoginAudit;
use App\Support\LoginDevice;
use App\Support\LoginLockout;
use App\Support\PasswordResetAudit;
use App\Support\PasswordResetCompletion;
use App\Support\PasswordResetGuard;
use App\Support\PasswordResetPhone;
use App\Support\PasswordResetRules;
use App\Support\PasswordResetTokens;
use App\Support\PhoneNumber;
use App\Support\RegistrationAccess;
use App\Support\RobotChallenge;
use App\Support\Turnstile;
use App\Support\UserPrivileges;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_code' => RegistrationAccess::rules(),
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $access = RegistrationAccess::assignment($validated['access_code']);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $access['role'],
            'level_id' => $access['level_id'],
            'password' => Hash::make($validated['password']),
        ]);

        event(new Registered($user));
        event(new Login('sanctum', $user, false));

        return response()->json($this->tokenResponse($user, $validated['device_name'] ?? null), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $email = Str::lower($validated['email']);
        $this->ensureLoginIsNotRateLimited($email, $request->ip());

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($this->loginThrottleKey($email, $request->ip()));
            app(UserActivityLogger::class)->logFailedLogin($user, $request);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->loginThrottleKey($email, $request->ip()));
        app(LoginLockout::class)->forgetAfterSignIn($user);

        $twoFactor = app(TwoFactorAuthentication::class);

        if ($user->two_factor_enabled && $twoFactor->ready() && ! $twoFactor->requires($user)) {
            app(UserActivityLogger::class)->logFailedLogin(
                $user,
                $request,
                'Sign-in codes are on for this account, but no email or verified mobile number can receive them.',
            );

            throw ValidationException::withMessages([
                'email' => 'Sign-in codes are on for this account, but no email or verified mobile number can receive them.',
            ]);
        }

        if ($twoFactor->requires($user)) {
            try {
                $challenge = $twoFactor->begin($user, $request->ip());
            } catch (TwoFactorDeliveryException $exception) {
                app(UserActivityLogger::class)->logFailedLogin($user, $request, $exception->getMessage());

                throw ValidationException::withMessages([
                    'email' => $exception->getMessage(),
                ]);
            }

            app(UserActivityLogger::class)->logLoginAttempt(
                $user,
                $request,
                'started two-factor',
                "{$user->name} entered the correct password and needs a sign-in code.",
            );

            return response()->json([
                'two_factor' => true,
                ...$twoFactor->describe($challenge),
                'challenge' => $challenge->uuid,
                'expires_in' => TwoFactorAuthentication::TTL_MINUTES * 60,
            ]);
        }

        event(new Login('sanctum', $user, false));

        return response()->json($this->tokenResponse($user, $validated['device_name'] ?? null));
    }

    public function twoFactor(Request $request, TwoFactorAuthentication $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'challenge' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:12'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $challenge = $twoFactor->findOpen($validated['challenge']);

        if (! $challenge instanceof TwoFactorChallenge || ! $challenge->user instanceof User) {
            throw ValidationException::withMessages([
                'code' => 'This sign-in code expired. Sign in again to get a new one.',
            ]);
        }

        $twoFactor->verify($challenge, $validated['code']);
        $user = $challenge->user;
        event(new Login('sanctum', $user, false));

        return response()->json($this->tokenResponse($user, $validated['device_name'] ?? null));
    }

    public function twoFactorSend(Request $request, TwoFactorAuthentication $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'challenge' => ['required', 'uuid'],
            'channel' => ['required', 'in:sms,email'],
        ]);

        $challenge = $twoFactor->findOpen($validated['challenge']);

        if (! $challenge instanceof TwoFactorChallenge) {
            throw ValidationException::withMessages([
                'challenge' => 'This sign-in code expired. Sign in again to get a new one.',
            ]);
        }

        try {
            $twoFactor->send($challenge, $validated['channel']);
        } catch (TwoFactorDeliveryException $exception) {
            throw ValidationException::withMessages([
                'channel' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'two_factor' => true,
            ...$twoFactor->describe($challenge->fresh()),
            'challenge' => $challenge->uuid,
        ]);
    }

    public function sendTwoFactorPhone(Request $request, TwoFactorAuthentication $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ]);

        try {
            $twoFactor->requestPhoneCode($request->user(), $validated['phone']);
        } catch (TwoFactorDeliveryException $exception) {
            throw ValidationException::withMessages([
                'phone' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'A verification code was sent to '.PhoneNumber::mask(PhoneNumber::e164($validated['phone'])).'.',
        ]);
    }

    public function confirmTwoFactorPhone(Request $request, TwoFactorAuthentication $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $twoFactor->confirmPhone($request->user(), $validated['code']);

        return response()->json([
            'message' => 'The mobile number is verified.',
            'user' => $this->userPayload($request->user()->fresh()),
        ]);
    }

    public function updateTwoFactor(Request $request, TwoFactorAuthentication $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'channel' => ['nullable', 'in:sms,email'],
        ]);

        $twoFactor->save($request->user(), $request->boolean('enabled'), $validated['channel'] ?? null);

        return response()->json([
            'message' => $request->boolean('enabled') ? 'Sign-in codes are on.' : 'Sign-in codes are off.',
            'user' => $this->userPayload($request->user()->fresh()),
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $this->userPayload($user),
            'privileges' => UserPrivileges::for($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(UserPrivileges::allows($user, 'manage-profile'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $user->avatar = $request->file('avatar')->store('avatars', 'public');
        }

        $user->save();

        return response()->json([
            'message' => 'Profile updated.',
            'user' => $this->userPayload($user->fresh()),
        ]);
    }

    public function privileges(Request $request): JsonResponse
    {
        return response()->json(UserPrivileges::for($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user instanceof User) {
            $user->forceFill(['last_logout_at' => now()])->saveQuietly();
            UserPresenceDevice::markLoggedOut($user, LoginDevice::detect($request, 'sanctum'));
            LoginAudit::record($user, UserLoginLog::LOGOUT, $request, 'sanctum');
        }

        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Logged out.',
        ]);
    }

    public function forgotPasswordChallenge(): JsonResponse
    {
        $challenge = RobotChallenge::enabled() ? RobotChallenge::make() : null;

        return response()->json([
            'robot_challenge' => RobotChallenge::publicPayload($challenge),
            'turnstile_required' => Turnstile::enabled(),
        ]);
    }

    public function forgotPassword(Request $request, PasswordResetGuard $guard, PasswordResetAudit $audit): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $guard->assertHuman($request, false);

        $validated = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
        ]);

        $email = $validated['email'];
        $generic = response()->json([
            'message' => PasswordResetGuard::GENERIC_STATUS,
        ]);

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
            $audit->record(null, $request, 'requested password reset', 'rejected', ['email' => $email, 'reason' => 'unknown account']);

            throw ValidationException::withMessages([
                'email' => [PasswordResetGuard::UNKNOWN_ACCOUNT],
            ]);
        }

        if (! $guard->eligibleAccount($user)) {
            $guard->dummyWork();
            $audit->record($user, $request, 'requested password reset', 'rejected', ['email' => $email, 'reason' => 'ineligible account']);

            throw ValidationException::withMessages([
                'email' => [PasswordResetGuard::INELIGIBLE_ACCOUNT],
            ]);
        }

        $audit->record($user, $request, 'requested password reset', 'accepted', ['email' => $email]);
        $guard->dispatchSend((int) $user->id);

        return $generic;
    }

    public function resetPassword(
        Request $request,
        PasswordResetTokens $tokens,
        PasswordResetPhone $phone,
        PasswordResetGuard $guard,
        PasswordResetAudit $audit,
        PasswordResetCompletion $completion,
    ): JsonResponse {
        $email = strtolower(trim((string) $request->input('email')));
        $token = (string) $request->input('token');

        if ($guard->tooManyTokenAttempts($request->ip())) {
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        $guard->hitTokenAttempt($request->ip());
        $user = $tokens->userFor($email, $token);

        if (! $user instanceof User) {
            $audit->record(null, $request, 'submitted password reset', 'rejected', ['email' => $email]);

            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        if ($phone->required($user) && ! filled($request->input('code'))) {
            $phone->begin($user, $token, $request);
            $audit->record($user, $request, 'sent password reset code', 'sent', ['email' => $user->email]);

            throw ValidationException::withMessages([
                'code' => 'Enter the verification code sent to your phone.',
            ]);
        }

        try {
            $phone->verify($user, $token, (string) $request->input('code'), $request);
        } catch (ValidationException $exception) {
            $audit->record($user, $request, 'verified password reset code', 'failed', ['email' => $user->email]);

            throw $exception;
        }

        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => PasswordResetRules::for($user),
        ]);

        $completion->finish($user, (string) $request->input('password'), $request);

        return response()->json([
            'message' => 'Your password has been reset. Sign in with the new password.',
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', Rules\Password::defaults(), 'confirmed'],
        ]);

        $user = $request->user();
        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($token->id)->delete();
        }

        return response()->json([
            'message' => 'Password updated.',
        ]);
    }

    /**
     * @return array{token: string, token_type: string, user: array<string, mixed>, privileges: array<string, mixed>}
     */
    private function tokenResponse(User $user, ?string $deviceName): array
    {
        $token = $user->createToken($deviceName !== null && $deviceName !== '' ? $deviceName : 'mobile');

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
            'privileges' => UserPrivileges::for($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        $user->loadMissing('level');
        $company = $user->clientCompanies()->first();

        return [
            'id' => $user->id,
            'uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'level' => $user->level?->name,
            'client_company' => $company ? [
                'uuid' => $company->uuid,
                'name' => $company->name,
                'is_master' => (bool) $company->pivot->is_master,
            ] : null,
            'avatar_url' => $user->avatar_url,
            'initials' => $user->initials,
            'face_id' => [
                'enabled' => $user->webAuthnCredentials()->whereNull('disabled_at')->exists(),
                'count' => $user->webAuthnCredentials()->count(),
            ],
            'email_verified_at' => $user->email_verified_at,
            'two_factor' => $this->twoFactorPayload($user),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function twoFactorPayload(User $user): ?array
    {
        $twoFactor = app(TwoFactorAuthentication::class);

        if (! $twoFactor->ready()) {
            return null;
        }

        $twoFactorEmail = $twoFactor->emailAddress($user);

        return [
            'enabled' => (bool) $user->two_factor_enabled,
            'channel' => $user->two_factor_channel,
            'phone_verified' => $user->phone_verified_at !== null,
            'phone_masked' => $user->phone_verified_at ? PhoneNumber::mask($user->two_factor_phone) : null,
            'email_masked' => filter_var($twoFactorEmail, FILTER_VALIDATE_EMAIL) ? PhoneNumber::maskEmail($twoFactorEmail) : null,
        ];
    }

    private function ensureLoginIsNotRateLimited(string $email, ?string $ip): void
    {
        $key = $this->loginThrottleKey($email, $ip);

        if (! RateLimiter::tooManyAttempts($key, 5)) {
            return;
        }

        event(new Lockout(request()));
        app(UserActivityLogger::class)->logFailedLogin(
            User::query()->whereRaw('LOWER(email) = ?', [$email])->first(),
            request(),
            'Sign-in is paused for a moment.',
        );

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    private function loginThrottleKey(string $email, ?string $ip): string
    {
        return Str::transliterate(Str::lower($email).'|'.$ip);
    }
}
