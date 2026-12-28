<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\SmsSuppression;
use App\Services\UserActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;
use Twilio\Rest\Client;

class TwilioSmsSender implements SmsSender
{
    public function send(string $to, string $message, bool $authentication = false): void
    {
        $e164 = $authentication ? PhoneNumber::usE164($to) : PhoneNumber::e164($to);

        if ($e164 === null) {
            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }

        if (SmsSuppression::blocked($e164)) {
            throw new TwoFactorDeliveryException('This number has opted out of text messages. Use email.');
        }

        if ($authentication) {
            $this->limitAuthenticationSend($e164);
        }

        try {
            $client = new Client(
                (string) config('services.twilio.sid'),
                (string) config('services.twilio.token'),
            );

            $sent = $this->createMessage($client, $e164, $this->payload($message, $authentication));

            $mask = PhoneNumber::mask($e164);
            app(UserActivityLogger::class)->logSms(null, 'sent sms', 'A text message was sent to '.$mask.'.', [
                'phone_mask' => $mask,
                'message_sid' => is_string($sent->sid ?? null) ? $sent->sid : '',
            ]);
        } catch (TwoFactorDeliveryException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('SMS delivery failed.', [
                'to' => PhoneNumber::mask($e164),
                'error' => $exception::class,
            ]);

            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }
    }

    /**
     * @return array<string, string>
     */
    private function payload(string $message, bool $authentication): array
    {
        $payload = [
            'body' => $message,
            'statusCallback' => $this->statusCallback(),
        ];

        $service = trim((string) config('services.twilio.messaging_service_sid'));
        $from = trim((string) config('services.twilio.from'));

        if ($authentication && $service !== '') {
            $payload['messagingServiceSid'] = $service;

            return $payload;
        }

        if ($from !== '') {
            $payload['from'] = $from;

            return $payload;
        }

        if ($service !== '') {
            $payload['messagingServiceSid'] = $service;

            return $payload;
        }

        throw new TwoFactorDeliveryException('Text messages are not set up yet. Use email, or ask an administrator to finish the SMS sender.');
    }

    /**
     * @param  array<string, string>  $payload
     */
    protected function createMessage(Client $client, string $to, array $payload): object
    {
        return $client->messages->create($to, $payload);
    }

    private function statusCallback(): string
    {
        $configured = trim((string) config('services.twilio.status_callback_url'));

        return $configured !== '' ? $configured : route('twilio.webhook');
    }

    private function limitAuthenticationSend(string $e164): void
    {
        $ipKey = 'two-factor-otp-ip:'.(request()->ip() ?? 'unknown');
        $phoneKey = 'two-factor-otp-phone:'.$e164;

        if (RateLimiter::tooManyAttempts($ipKey, 5) || RateLimiter::tooManyAttempts($phoneKey, 5)) {
            throw new TwoFactorDeliveryException('Too many codes were sent. Wait a few minutes and try again.');
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($phoneKey, 600);
    }
}
