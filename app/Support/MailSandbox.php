<?php

namespace App\Support;

use App\Exceptions\MicrosoftGraphException;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MailSandbox
{
    public static function enabled(): bool
    {
        return (bool) config('mail.sandbox_only');
    }

    public static function isSynthetic(string $email): bool
    {
        $email = strtolower(trim($email));
        $host = strtolower((string) substr(strrchr($email, '@') ?: '', 1));

        if ($email === '' || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', 'example.com', 'example.org', 'example.net', 'example.edu'], true)) {
            return true;
        }

        if (str_starts_with($host, 'example.')) {
            return true;
        }

        foreach (['.example', '.test', '.invalid', '.localhost', '.example.com', '.example.org', '.example.net'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    public static function deliverable(array $addresses): array
    {
        if (! self::enabled()) {
            return array_values(array_filter(array_map(
                fn (string $address): string => strtolower(trim($address)),
                $addresses,
            )));
        }

        $sink = strtolower(trim((string) config('mail.sandbox_sink')));
        $sinkReady = $sink !== '' && filter_var($sink, FILTER_VALIDATE_EMAIL) !== false;
        $deliverable = [];

        foreach ($addresses as $address) {
            $address = strtolower(trim((string) $address));

            if ($address === '') {
                continue;
            }

            if (! self::isSynthetic($address) || ($sinkReady && $address === $sink)) {
                $deliverable[] = $address;

                continue;
            }

            if ($sinkReady) {
                Log::info('Mail sandbox redirected a synthetic recipient.');
                $deliverable[] = $sink;

                continue;
            }

            Log::info('Mail sandbox blocked a synthetic recipient.');
        }

        return array_values(array_unique($deliverable));
    }

    public static function assertProductionSender(string $mailbox): void
    {
        if (! app()->environment('production') || self::enabled()) {
            return;
        }

        $mailbox = strtolower(trim($mailbox));

        if ($mailbox === '' || ! self::senderAllowed($mailbox)) {
            throw new MicrosoftGraphException('This sender mailbox is not configured for outbound mail.');
        }
    }

    public static function senderAllowed(string $mailbox): bool
    {
        $mailbox = strtolower(trim($mailbox));
        $configured = array_map(
            fn (mixed $value): string => strtolower(trim((string) $value)),
            [
                config('services.microsoft.mail_from'),
                config('services.microsoft.notification_from'),
                config('services.microsoft.two_factor_mail_from'),
                config('contact.recipient'),
                'ricardo@gateway-ds.com',
            ],
        );

        if (in_array($mailbox, array_filter($configured), true)) {
            return true;
        }

        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'microsoft_mailbox')) {
            return false;
        }

        return User::query()
            ->whereRaw('lower(microsoft_mailbox) = ?', [$mailbox])
            ->exists();
    }

    public static function fixture(string $key, string $fallback): string
    {
        $value = strtolower(trim((string) config('mail.fixtures.'.$key, $fallback)));

        return $value !== '' ? $value : $fallback;
    }
}
