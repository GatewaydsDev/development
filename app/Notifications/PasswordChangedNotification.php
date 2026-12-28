<?php

namespace App\Notifications;

use App\Mail\PasswordChangedMail;
use App\Models\User;
use App\Notifications\Channels\MicrosoftGraphChannel;
use App\Support\MicrosoftAccountMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Notifications\Notification;

class PasswordChangedNotification extends Notification
{
    use Queueable;

    /**
     * @return list<class-string>
     */
    public function via(mixed $notifiable): array
    {
        return [MicrosoftGraphChannel::class];
    }

    public function toMail($notifiable): Mailable
    {
        return (new PasswordChangedMail(
            userEmail: $notifiable->getEmailForPasswordReset(),
            appName: config('app.name'),
            supportEmail: MicrosoftAccountMail::sender($notifiable instanceof User ? $notifiable : null)['mailbox'],
        ))->to($notifiable->routeNotificationFor('mail', $this));
    }

    /**
     * @return array{mailbox: string, to: string, subject: string, html: string, fromName: string}
     */
    public function toMicrosoftGraph(mixed $notifiable): array
    {
        $mail = $this->toMail($notifiable);
        $sender = MicrosoftAccountMail::sender($notifiable instanceof User ? $notifiable : null);

        return [
            'mailbox' => $sender['mailbox'],
            'to' => $notifiable->getEmailForPasswordReset(),
            'subject' => $mail->envelope()->subject,
            'html' => $mail->render(),
            'fromName' => $sender['fromName'],
            'user' => $sender['user'],
        ];
    }
}
