<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $userEmail,
        public string $appName,
        public string $supportEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Gateway Door Systems password was changed',
            tags: ['password-changed'],
            metadata: [
                'email_type' => 'password-changed',
                'user_email' => $this->userEmail,
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.password-changed-html',
            text: 'emails.password-changed-text',
        );
    }
}
