<?php

namespace App\Notifications;

use App\Models\ContactSubmission;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ContactFormSmsNotification extends Notification
{
    use Queueable;

    public function __construct(public ContactSubmission $submission) {}

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        $submission = $this->submission;
        $parts = [
            'New Gateway contact form submission.',
            "Name: {$submission->name}",
            "Email: {$submission->email}",
        ];

        if (is_string($submission->phone_number) && $submission->phone_number !== '') {
            $parts[] = "Phone: {$submission->phone_number}";
        }

        if (is_string($submission->organization) && $submission->organization !== '') {
            $parts[] = "Organization: {$submission->organization}";
        }

        $location = collect([$submission->address, $submission->state, $submission->country])
            ->filter(fn ($value): bool => is_string($value) && $value !== '')
            ->implode(', ');

        if ($location !== '') {
            $parts[] = "Location: {$location}";
        }

        $parts[] = 'Message: '.str($submission->message)->limit(160);

        return implode("\n", $parts);
    }
}
