<?php

namespace App\Mail;

use App\Models\ContactSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactSubmissionReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ContactSubmission $submission
    ) {}

    public function envelope(): Envelope
    {
        $metadata = array_filter([
            'email_type' => 'contact-request',
            'submission_id' => (string) $this->submission->id,
            'sender' => str($this->submission->email)->limit(80, '')->toString(),
            'source' => str((string) $this->submission->source_url)->limit(80, '')->toString(),
        ], fn (string $value): bool => $value !== '');

        $inquiry = trim((string) $this->submission->project_type);
        $inquiryTypes = [
            'General Inquiry',
            'Registration / Portal Access',
            'Request a Quote',
            'Project Review',
        ];

        return new Envelope(
            replyTo: [$this->submission->email],
            subject: in_array($inquiry, $inquiryTypes, true)
                ? 'Gateway Door Systems: '.$inquiry.' from '.$this->submission->name
                : 'New secure door contact request from '.$this->submission->name,
            tags: ['contact-request'],
            metadata: $metadata,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.contact-submission',
            text: 'emails.contact-submission-text',
        );
    }
}
