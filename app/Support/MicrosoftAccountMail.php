<?php

namespace App\Support;

use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Services\MicrosoftGraphMailService;

class MicrosoftAccountMail
{
    /**
     * @return array{user: ?User, mailbox: string, fromName: string}
     */
    public static function sender(?User $account = null): array
    {
        $sessionUser = auth()->user();

        if ($sessionUser instanceof User && self::mailbox($sessionUser) !== '') {
            return self::fromUser($sessionUser);
        }

        $pending = self::pendingTwoFactorUser();

        if ($pending instanceof User && self::mailbox($pending) !== '') {
            return self::fromUser($pending);
        }

        if ($account instanceof User && self::mailbox($account) !== '') {
            return self::fromUser($account);
        }

        $machine = self::machineUser();

        if ($machine instanceof User) {
            return self::fromUser($machine);
        }

        $mailbox = strtolower(trim((string) config('services.microsoft.mail_from', 'sales@gateway-ds.com')));

        return [
            'user' => null,
            'mailbox' => $mailbox,
            'fromName' => (string) config('services.microsoft.mail_from_name', 'Gateway Door Systems'),
        ];
    }

    public static function sendHtml(string $to, string $subject, string $html, ?User $account = null, ?string $fromName = null, ?string $mailbox = null): void
    {
        $sender = self::sender($account);
        $graph = app(MicrosoftGraphMailService::class);
        $name = trim((string) ($fromName ?: $sender['fromName']));
        $fromMailbox = strtolower(trim((string) $mailbox));

        if ($fromMailbox !== '' && filter_var($fromMailbox, FILTER_VALIDATE_EMAIL) !== false) {
            $graph->sendFromMailbox(
                $fromMailbox,
                $to,
                $subject,
                $html,
                $name,
            );

            return;
        }

        if ($sender['user'] instanceof User) {
            $graph->actingAs($sender['user'])->sendComposed(
                $sender['mailbox'],
                [$to],
                $subject,
                $html,
                'HTML',
                fromName: $name,
            );

            return;
        }

        $graph->sendFromMailbox(
            $sender['mailbox'],
            $to,
            $subject,
            $html,
            $name,
        );
    }

    public static function twoFactorFromName(): string
    {
        $name = trim((string) config('services.microsoft.two_factor_mail_from_name', 'GDS 2 Factor'));

        return $name !== '' ? $name : 'GDS 2 Factor';
    }

    public static function twoFactorMailbox(): string
    {
        $mailbox = strtolower(trim((string) config('services.microsoft.two_factor_mail_from', '')));

        return filter_var($mailbox, FILTER_VALIDATE_EMAIL) !== false ? $mailbox : '';
    }

    /**
     * @return array{user: User, mailbox: string, fromName: string}
     */
    private static function fromUser(User $user): array
    {
        return [
            'user' => $user,
            'mailbox' => self::mailbox($user),
            'fromName' => 'Gateway Door Systems',
        ];
    }

    private static function mailbox(User $user): string
    {
        $mailbox = strtolower(trim((string) $user->microsoft_mailbox));

        return filter_var($mailbox, FILTER_VALIDATE_EMAIL) !== false ? $mailbox : '';
    }

    private static function pendingTwoFactorUser(): ?User
    {
        $uuid = data_get(session('two_factor_login'), 'challenge');

        if (! is_string($uuid) || $uuid === '') {
            return null;
        }

        $challenge = TwoFactorChallenge::query()->where('uuid', $uuid)->first();

        return $challenge?->user instanceof User ? $challenge->user : null;
    }

    private static function machineUser(): ?User
    {
        return User::query()
            ->whereNotNull('microsoft_mailbox')
            ->where('microsoft_mailbox', '!=', '')
            ->orderByDesc('is_master')
            ->orderBy('id')
            ->get()
            ->first(function (User $user): bool {
                return self::mailbox($user) !== '' && ($user->isMaster() || $user->isSuperAdmin());
            });
    }
}
