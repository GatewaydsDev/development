<?php

namespace App\Jobs;

use App\Models\User;
use App\Support\PasswordResetGuard;
use App\Support\PasswordResetLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendPasswordResetLinkJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public ?int $userId) {}

    public function handle(): void
    {
        if ($this->userId === null) {
            return;
        }

        $user = User::query()->find($this->userId);

        if (! $user instanceof User || ! app(PasswordResetGuard::class)->eligibleAccount($user)) {
            return;
        }

        try {
            app(PasswordResetLink::class)->send($user);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
