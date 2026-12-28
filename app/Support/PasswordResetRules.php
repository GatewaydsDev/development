<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Validation\Rules\Password;

class PasswordResetRules
{
    /**
     * @return list<mixed>
     */
    public static function for(?User $user): array
    {
        return [
            'required',
            'confirmed',
            Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised(),
            function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                if (! $user instanceof User || ! is_string($value)) {
                    return;
                }

                if (app(PasswordHistory::class)->reused($user, $value)) {
                    $fail('Choose a password you have not used on this account before.');
                }
            },
        ];
    }
}
