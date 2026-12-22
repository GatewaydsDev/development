<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Support\MicrosoftAccountMail;
use Illuminate\Notifications\Notification;

class MicrosoftGraphChannel
{
    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toMicrosoftGraph')) {
            return;
        }

        $message = $notification->toMicrosoftGraph($notifiable);
        $account = ($message['user'] ?? null) instanceof User
            ? $message['user']
            : ($notifiable instanceof User ? $notifiable : null);

        MicrosoftAccountMail::sendHtml(
            (string) ($message['to'] ?? ''),
            (string) ($message['subject'] ?? ''),
            (string) ($message['html'] ?? ''),
            $account,
        );
    }
}
