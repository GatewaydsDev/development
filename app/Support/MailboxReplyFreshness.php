<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class MailboxReplyFreshness
{
    public const TIMEZONE = 'America/New_York';

    public static function since(): Carbon
    {
        return now(self::TIMEZONE)->startOfDay()->utc();
    }

    public static function isFresh(mixed $receivedAt): bool
    {
        if (! is_string($receivedAt) || trim($receivedAt) === '') {
            return false;
        }

        try {
            return Carbon::parse($receivedAt)->gte(self::since());
        } catch (\Throwable) {
            return false;
        }
    }
}
