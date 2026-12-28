<?php

namespace App\Support;

/** Leaves bounce notices, blocked mail, and marketing newsletters out of reply checks. */
class MailboxReplyFilter
{
    public static function skip(string $from, string $subject, string $preview = ''): bool
    {
        if (MailBounceFilter::isBounce($from, $subject)) {
            return true;
        }

        $haystack = mb_strtolower($from.' '.$subject.' '.$preview);

        return preg_match('/\b(usfcr|noreply|no-reply|newsletter|unsubscribe|marketing|spam|junk)\b/u', $haystack) === 1
            || preg_match('/\b(out of office|automatic reply|auto[- ]?reply|recall:|message recall)\b/u', $haystack) === 1;
    }
}
