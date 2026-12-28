<?php

namespace App\Jobs;

use App\Models\ContactSubmission;
use App\Notifications\ContactFormSmsNotification;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

class SendContactFormSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public ContactSubmission $submission) {}

    public function handle(): void
    {
        $to = PhoneNumber::e164((string) config('services.twilio.to'));

        if ($to === null) {
            return;
        }

        Notification::route('sms', $to)->notifyNow(new ContactFormSmsNotification($this->submission));
    }
}
