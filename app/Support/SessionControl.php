<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class SessionControl
{
    public static function invalidate(User $user, bool $keepCurrent = false): void
    {
        $at = now();
        $user->forceFill(['sessions_invalid_before' => $at])->saveQuietly();

        if ($keepCurrent && (int) Auth::id() === (int) $user->id && request()->hasSession()) {
            request()->session()->put('authenticated_at', $at->getTimestamp());
        }
    }
}
