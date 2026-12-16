<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;
use Throwable;
use Twilio\Rest\Client;

class TwilioSmsSender implements SmsSender
{
    public function send(string $to, string $message): void
    {
        try {
            $client = new Client(
                (string) config('services.twilio.sid'),
                (string) config('services.twilio.token'),
            );

            $client->messages->create($to, [
                'from' => (string) config('services.twilio.from'),
                'body' => $message,
            ]);
        } catch (Throwable $exception) {
            Log::warning('SMS delivery failed.', [
                'to' => PhoneNumber::mask($to),
                'error' => $exception::class,
            ]);

            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }
    }
}
