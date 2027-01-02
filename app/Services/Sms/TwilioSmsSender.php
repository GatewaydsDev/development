<?php

namespace App\Services\Sms;

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\SmsSuppression;
use App\Services\UserActivityLogger;
use App\Support\PhoneNumber;
use App\Support\SmsSendTrace;
use App\Support\TwilioConfig;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;
use Twilio\Rest\Client;

class TwilioSmsSender implements SmsSender
{
    public function send(string $to, string $message, bool $authentication = false): void
    {
        $trace = app(SmsSendTrace::class);
        $e164 = $authentication ? PhoneNumber::usE164($to) : PhoneNumber::e164($to);

        if ($e164 === null) {
            $trace->add('The mobile number could not be formatted for Twilio.');
            throw new TwoFactorDeliveryException('The text message could not be sent. Try email, or try again in a moment.');
        }

        $trace->add('Mobile number accepted as '.PhoneNumber::mask($e164).'.');

        if (SmsSuppression::blocked($e164)) {
            $trace->add('This number is on the STOP list, so Twilio was not contacted.');
            throw new TwoFactorDeliveryException('This number has opted out of text messages. Use email.');
        }

        $trace->add('The number is not opted out.');

        if ($authentication) {
            $this->limitAuthenticationSend($e164);
            $trace->add('Sign-in text rate limit checked.');
        }

        try {
            $trace->add(TwilioConfig::hasAccountSid() ? 'Twilio account SID is configured.' : 'Twilio account SID is missing.');
            $trace->add(TwilioConfig::hasAuthToken()
                ? 'Twilio auth token is configured.'
                : (TwilioConfig::hasApiKey() ? 'Twilio API key is configured.' : 'Twilio auth token is missing.'));
            $trace->add('Connecting to Twilio.');

            $client = TwilioConfig::client();

            $payload = $this->payload($message);
            $trace->add(isset($payload['messagingServiceSid'])
                ? 'Using the Twilio messaging service for this sign-in text.'
                : 'Using the Twilio from-number for this text.');
            $trace->add('Sending the message to Twilio.');

            $sent = $this->createMessage($client, $e164, $payload);
            $sid = is_string($sent->sid ?? null) ? $sent->sid : '';
            $trace->add($sid !== ''
                ? 'Twilio accepted the message ('.substr($sid, 0, 6).'…).'
                : 'Twilio accepted the message.');

            $mask = PhoneNumber::mask($e164);
            app(UserActivityLogger::class)->logSms(null, 'sent sms', 'A text message was sent to '.$mask.'.', [
                'phone_mask' => $mask,
                'message_sid' => is_string($sent->sid ?? null) ? $sent->sid : '',
            ]);
        } catch (TwoFactorDeliveryException $exception) {
            $trace->add($exception->getMessage());
            throw $exception;
        } catch (Throwable $exception) {
            $trace->add('Twilio returned an error while sending the message.');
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
    private function payload(string $message): array
    {
        $payload = [
            'body' => $message,
            'statusCallback' => $this->statusCallback(),
        ];

        $service = TwilioConfig::messagingServiceSid();
        $from = TwilioConfig::from();

        if ($service !== '') {
            $payload['messagingServiceSid'] = $service;

            return $payload;
        }

        if ($from !== '') {
            $payload['from'] = $from;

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
        $configured = TwilioConfig::statusCallbackUrl();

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
