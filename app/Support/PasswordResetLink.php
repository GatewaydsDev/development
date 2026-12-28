<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Throwable;

class PasswordResetLink
{
    public const SENT = 'sent';

    public function __construct(private PasswordResetTokens $tokens) {}

    public function send(User $user): string
    {
        $token = $this->tokens->issue($user);

        try {
            $user->notify(new ResetPasswordNotification($token));
        } catch (Throwable $exception) {
            report($exception);
            $this->tokens->consume($user);

            throw $exception;
        }

        return self::SENT;
    }
}
