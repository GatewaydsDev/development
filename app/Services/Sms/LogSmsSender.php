<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\SmsSuppression;
use App\Support\PhoneNumber;
use App\Support\SmsSendTrace;
use Illuminate\Support\Facades\Log;

class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message, bool $authentication = false): void
    {
        $trace = app(SmsSendTrace::class);
        $normalized = $authentication ? PhoneNumber::usE164($to) : PhoneNumber::e164($to);

        if ($normalized === null) {
            $trace->add('The mobile number could not be formatted for Twilio.');
            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }

        $to = $normalized;
        $trace->add('Mobile number accepted as '.PhoneNumber::mask($to).'.');

        if (SmsSuppression::blocked($to)) {
            $trace->add('This number is on the STOP list, so Twilio was not contacted.');
            throw new TwoFactorDeliveryException('This number has opted out of text messages. Use email.');
        }

        $trace->add('The number is not opted out.');
        $trace->add('Twilio is not fully configured in this environment.');

        if (app()->environment('local')) {
            $trace->add('Local mode kept the text in the application log. Twilio was not contacted.');
            Log::info('Local SMS was kept in the log because Twilio is not configured.', [
                'to' => PhoneNumber::mask($to),
                'local_message' => $message,
            ]);

            return;
        }

        if (app()->environment('testing')) {
            $trace->add('Testing mode accepted the text without contacting Twilio.');

            return;
        }

        $trace->add('Twilio was not contacted because the SMS sender is not set up.');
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
