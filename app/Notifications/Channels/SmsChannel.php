<?php

namespace App\Notifications\Channels;

use App\Services\Sms\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Notifications\Notification;

class SmsChannel
{
    public function __construct(private readonly SmsSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toSms')) {
            return;
        }

        $to = $notifiable->routeNotificationFor('sms', $notification);
        $e164 = is_string($to) ? PhoneNumber::e164($to) : null;
        $body = $notification->toSms($notifiable);

        if ($e164 === null || ! is_string($body) || trim($body) === '') {
            return;
        }

        $this->sender->send($e164, $body);
    }
}
