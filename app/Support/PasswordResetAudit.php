<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserActivity;
use App\Services\UserActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PasswordResetAudit
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(?User $user, Request $request, string $action, string $outcome, array $metadata = []): void
    {
        $email = Str::limit(strtolower(trim((string) ($metadata['email'] ?? $request->input('email') ?? $user?->email ?? ''))), 255, '');

        unset($metadata['password'], $metadata['password_confirmation'], $metadata['token'], $metadata['code']);

        app(UserActivityLogger::class)->logAnonymous(
            user: $user,
            eventType: UserActivity::TYPE_PASSWORD_RESET,
            action: $action,
            description: 'Password reset '.$outcome.'.',
            request: $request,
            metadata: array_merge([
                'email' => $email,
                'outcome' => $outcome,
            ], $metadata),
            pageName: 'Password reset',
        );
    }
}
