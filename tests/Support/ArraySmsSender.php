<?php

namespace Tests\Support;

use App\Services\Sms\SmsSender;

class ArraySmsSender implements SmsSender
{
    /** @var list<array{to: string, message: string}> */
    public array $messages = [];

    public function send(string $to, string $message, bool $authentication = false): void
    {
        $this->messages[] = ['to' => $to, 'message' => $message, 'authentication' => $authentication];
    }

    public function latestCode(): string
    {
        $message = $this->messages[array_key_last($this->messages)]['message'] ?? '';
        preg_match('/\d{6}/', $message, $matches);

        return $matches[0] ?? '';
    }
}
