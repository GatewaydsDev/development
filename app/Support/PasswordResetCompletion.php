<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetCompletion
{
    public function __construct(
        private PasswordHistory $history,
        private PasswordResetTokens $tokens,
        private PasswordResetAudit $audit,
    ) {}

    public function finish(User $user, string $plainPassword, Request $request): void
    {
        $this->history->remember($user);

        $user->forceFill([
            'password' => Hash::make($plainPassword),
            'remember_token' => Str::random(60),
        ])->save();

        $this->tokens->consume($user);
        SessionControl::invalidate($user);
        $user->tokens()->delete();

        event(new PasswordReset($user));

        try {
            $user->notify(new PasswordChangedNotification);
        } catch (Throwable $exception) {
            report($exception);
        }

        $this->audit->record($user, $request, 'completed password reset', 'completed', [
            'email' => $user->email,
        ]);
    }
}
