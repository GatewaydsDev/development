<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\UserActivityLogger;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class LogOutgoingMail
{
    public function handle(MessageSent $event): void
    {
        $message = $event->sent->getOriginalMessage();

        if (! $message instanceof Email) {
            return;
        }

        $headers = $message->getHeaders();
        $recordType = $headers->has('X-Gateway-Audit-Model')
            ? $headers->get('X-Gateway-Audit-Model')?->getBodyAsString()
            : null;
        $recordId = $headers->has('X-Gateway-Audit-Id')
            ? $headers->get('X-Gateway-Audit-Id')?->getBodyAsString()
            : null;
        $template = $headers->has('X-Gateway-Audit-Template')
            ? $headers->get('X-Gateway-Audit-Template')?->getBodyAsString()
            : null;

        app(UserActivityLogger::class)->logEmail(
            actor: Auth::user() instanceof User ? Auth::user() : null,
            recipients: array_map(
                fn (Address $address): string => $address->getAddress(),
                $message->getTo(),
            ),
            subjectLine: (string) $message->getSubject(),
            template: is_string($template) && $template !== '' ? $template : null,
            recordType: is_string($recordType) && $recordType !== '' ? $recordType : null,
            recordId: is_numeric($recordId) ? (int) $recordId : null,
        );
    }
}
