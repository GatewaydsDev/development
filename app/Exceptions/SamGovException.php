<?php

namespace App\Exceptions;

use RuntimeException;

class SamGovException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502)
    {
        parent::__construct(self::redact($message));
    }

    /**
     * Remove an API key or authenticated request URL from a message before it is shown or logged.
     */
    public static function redact(string $message): string
    {
        $message = preg_replace('/https?:\/\/\S+/i', '[redacted-url]', $message) ?? $message;
        $message = preg_replace('/api_key=[^&\s"\']+/i', 'api_key=[redacted]', $message) ?? $message;
        $message = preg_replace('/SAM-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '[redacted]', $message) ?? $message;

        return $message;
    }
}
