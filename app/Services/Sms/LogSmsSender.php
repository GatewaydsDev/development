<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\SmsSuppression;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message, bool $authentication = false): void
    {
        $normalized = $authentication ? PhoneNumber::usE164($to) : PhoneNumber::e164($to);

        if ($normalized === null) {
            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }

        $to = $normalized;

        if (SmsSuppression::blocked($to)) {
            throw new TwoFactorDeliveryException('This number has opted out of text messages. Use email.');
        }

        if (app()->environment('local')) {
            Log::info('Local SMS was kept in the log because Twilio is not configured.', [
                'to' => PhoneNumber::mask($to),
                'local_message' => $message,
            ]);

            return;
        }

        if (app()->environment('testing')) {
            return;
        }

        Log::warning('SMS was not sent because Twilio is not configured.', [
            'to' => PhoneNumber::mask($to),
            'authentication' => $authentication,
            'has_sid' => trim((string) config('services.twilio.sid')) !== '',
            'has_token' => trim((string) config('services.twilio.token')) !== '',
            'has_from' => trim((string) config('services.twilio.from')) !== '',
            'has_messaging_service' => trim((string) config('services.twilio.messaging_service_sid')) !== '',
        ]);

        throw new TwoFactorDeliveryException('Text messages are not set up yet. Use email, or ask an administrator to finish the SMS sender.');
    }
}
