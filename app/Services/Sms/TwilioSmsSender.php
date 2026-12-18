<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\SmsSuppression;
use App\Services\UserActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;
use Throwable;
use Twilio\Rest\Client;

class TwilioSmsSender implements SmsSender
{
    public function send(string $to, string $message): void
    {
        $e164 = PhoneNumber::e164($to);

        if ($e164 === null) {
            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }

        if (SmsSuppression::blocked($e164)) {
            throw new TwoFactorDeliveryException('This number has opted out of text messages. Use email.');
        }

        try {
            $client = new Client(
                (string) config('services.twilio.sid'),
                (string) config('services.twilio.token'),
            );

            $sent = $client->messages->create($e164, [
                'from' => (string) config('services.twilio.from'),
                'body' => $message,
                'statusCallback' => route('twilio.webhook'),
            ]);

            $mask = PhoneNumber::mask($e164);
            app(UserActivityLogger::class)->logSms(null, 'sent sms', 'A text message was sent to '.$mask.'.', [
                'phone_mask' => $mask,
                'message_sid' => is_string($sent->sid ?? null) ? $sent->sid : '',
            ]);
        } catch (Throwable $exception) {
            Log::warning('SMS delivery failed.', [
                'to' => PhoneNumber::mask($e164),
                'error' => $exception::class,
            ]);

            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }
    }
}
