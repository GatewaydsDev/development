<?php

namespace App\Exceptions;

class SamGovQuotaException extends SamGovException
{
    public function __construct(
        string $message,
        public readonly string $recordedAt,
    ) {
        parent::__construct($message, 429);
    }
}
