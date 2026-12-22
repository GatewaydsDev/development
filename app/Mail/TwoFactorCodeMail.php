<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class TwoFactorCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code, public string $fromEmail = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '2-factor');
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'X-Gateway-Audit-Template' => 'two_factor',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.two-factor-code-html',
            text: 'mail.two-factor-code',
        );
    }
}
