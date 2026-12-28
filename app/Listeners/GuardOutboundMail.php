<?php

namespace App\Listeners;

use App\Support\MailSandbox;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class GuardOutboundMail
{
    public function handle(MessageSending $event): ?bool
    {
        if (! MailSandbox::enabled()) {
            return null;
        }

        $message = $event->message;

        if (! $message instanceof Email) {
            return null;
        }

        $to = MailSandbox::deliverable(self::addresses($message->getTo()));
        $cc = MailSandbox::deliverable(self::addresses($message->getCc()));
        $bcc = MailSandbox::deliverable(self::addresses($message->getBcc()));

        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }

        $headers = $message->getHeaders();
        $headers->remove('To');
        $headers->remove('Cc');
        $headers->remove('Bcc');

        if ($to !== []) {
            $message->to(...self::toAddresses($to));
        }

        if ($cc !== []) {
            $message->cc(...self::toAddresses($cc));
        }

        if ($bcc !== []) {
            $message->bcc(...self::toAddresses($bcc));
        }

        return null;
    }

    /**
     * @param  list<Address>  $addresses
     * @return list<string>
     */
    private static function addresses(array $addresses): array
    {
        return array_map(fn (Address $address): string => $address->getAddress(), $addresses);
    }

    /**
     * @param  list<string>  $addresses
     * @return list<Address>
     */
    private static function toAddresses(array $addresses): array
    {
        return array_map(fn (string $address): Address => new Address($address), $addresses);
    }
}
