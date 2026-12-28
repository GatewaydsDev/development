<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;

interface SmsSender
{
    /**
     * @throws TwoFactorDeliveryException
     */
    public function send(string $to, string $message, bool $authentication = false): void;
}
