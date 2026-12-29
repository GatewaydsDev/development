<?php

namespace App\Support;

class MailboxAiContext
{
    /**
     * @return array{current: string, previous: string}
     */
    public static function splitBodies(string $body): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $body));

        if ($text === '') {
            return ['current' => '', 'previous' => ''];
        }

        $lines = explode("\n", $text);
        $boundary = null;

        foreach ($lines as $index => $line) {
            if (self::isBoundary($lines, $index)) {
                $boundary = $index;
                break;
            }
        }

        if ($boundary === null) {
            return ['current' => $text, 'previous' => ''];
        }

        return [
            'current' => trim(implode("\n", array_slice($lines, 0, $boundary))),
            'previous' => trim(implode("\n", array_slice($lines, $boundary))),
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{
     *     rfq_numbers: list<string>,
     *     project_names: list<string>,
     *     specs: list<string>,
     *     contacts: list<string>
     * }
     */
    public static function detect(array $message): array
    {
        $subject = (string) ($message['subject'] ?? '');
        $body = (string) ($message['body'] ?? '');
        $text = $subject."\n".$body;
        $rfq = [];

        if (preg_match_all('/\b(?:GDS\s+)?RFQ\s*[#:\-]?\s*([A-Z0-9][A-Z0-9\-\/]{2,})\b/i', $text, $matches) > 0) {
            foreach ($matches[0] as $match) {
                $rfq[] = trim($match);
            }
        }

        $metadata = MailboxReplyMetadata::extract(['subject' => $subject], $message);

        if ($metadata['rfq_number'] !== '') {
            $rfq[] = $metadata['rfq_number'];
        }

        $projects = [];

        if ($metadata['project_name'] !== '') {
            $projects[] = $metadata['project_name'];
        }

        if (preg_match_all('/\b([A-Z][A-Za-z0-9&.,\'\- ]{6,80}(?:Facility|Project|Addendum|Building|School|Hospital|Plant))\b/', $text, $projectMatches) > 0) {
            foreach ($projectMatches[1] as $name) {
                $projects[] = trim($name);
            }
        }

        $specs = [];
        $needles = [
            'overhead door', 'overhead doors', 'coiling', 'sectional', 'cornell', 'clopay',
            'ohd', 'raynor', 'wash-bay', 'wash bay', 'hollow metal', 'storefront',
        ];
        $haystack = mb_strtolower($text);

        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                $specs[] = $needle;
            }
        }

        $contacts = [];

        foreach ([(string) ($message['from'] ?? ''), ...self::addressList($message['to'] ?? []), ...self::addressList($message['cc'] ?? [])] as $address) {
            $label = trim(preg_replace('/<[^>]+>/', '', $address) ?? $address);

            if ($label !== '' && ! str_contains($label, '@')) {
                $contacts[] = $label;
            }
        }

        if (preg_match_all('/\b([A-Z][a-z]+(?:\s+[A-Z][a-z]+)+)\b/', $text, $nameMatches) > 0) {
            foreach ($nameMatches[1] as $name) {
                $contacts[] = $name;
            }
        }

        return [
            'rfq_numbers' => array_values(array_unique($rfq)),
            'project_names' => array_values(array_unique($projects)),
            'specs' => array_values(array_unique($specs)),
            'contacts' => array_values(array_unique(array_slice($contacts, 0, 12))),
        ];
    }

    /**
     * @param  list<string>  $lines
     */
    private static function isBoundary(array $lines, int $index): bool
    {
        $line = trim($lines[$index] ?? '');

        if ($line === '') {
            return false;
        }

        if (
            preg_match('/^(?:On .{1,300} wrote:|El .{1,300} escribió:)$/i', $line) === 1
            || preg_match('/^[-_]{2,}\s*(?:Original Message|Forwarded message|Mensaje original|Mensaje reenviado)\s*[-_]{2,}$/i', $line) === 1
            || (preg_match('/^>{1,}\s*/', $line) === 1 && preg_match('/^>{1,}\s*/', trim($lines[$index - 1] ?? '')) !== 1)
        ) {
            return true;
        }

        if (preg_match('/^(?:From|De):\s*.+/i', $line) !== 1) {
            return false;
        }

        $nearby = array_map('trim', array_slice($lines, $index + 1, 6));
        $hasDate = false;
        $hasRecipient = false;

        foreach ($nearby as $item) {
            if (preg_match('/^(?:Sent|Date|Enviado|Fecha):/i', $item) === 1) {
                $hasDate = true;
            }

            if (preg_match('/^(?:To|Subject|Para|Asunto):/i', $item) === 1) {
                $hasRecipient = true;
            }
        }

        return $hasDate && $hasRecipient;
    }

    /**
     * @return list<string>
     */
    private static function addressList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(fn (mixed $item): string => trim((string) $item), $value)));
    }
}
