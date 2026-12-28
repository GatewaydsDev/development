<?php

namespace App\Services\Sms;

interface SmsSender
{
    /**
     * @throws \App\Exceptions\TwoFactorDeliveryException
     */
    public function send(string $to, string $message): void;
}
