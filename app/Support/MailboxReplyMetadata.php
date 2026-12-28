<?php

namespace App\Support;

class MailboxReplyMetadata
{
    /**
     * @return array{
     *     sender: string,
     *     sender_email: string,
     *     subject: string,
     *     project_name: string,
     *     rfq_number: string,
     *     deadline: string,
     *     questions: list<string>,
     *     has_attachments: bool
     * }
     */
    public static function extract(array $summary, array $message): array
    {
        $from = (string) ($message['from'] ?? $summary['from'] ?? '');
        $subject = trim((string) ($message['subject'] ?? $summary['subject'] ?? ''));
        $body = trim((string) ($message['body'] ?? $summary['preview'] ?? ''));
        $text = $subject."\n".$body;

        return [
            'sender' => $from,
            'sender_email' => self::email($from !== '' ? $from : (string) ($summary['from_email'] ?? '')),
            'subject' => $subject !== '' ? $subject : '(No subject)',
            'project_name' => self::projectName($subject, $body),
            'rfq_number' => self::firstMatch($text, '/\b(?:RFQ|quote|quotation|bid)\s*(?:#|no\.?|number)?\s*[:\-]?\s*([A-Z0-9][A-Z0-9\-\/]{2,})\b/i'),
            'deadline' => self::firstMatch($text, '/\b(?:due|deadline|return(?:ed)? by|needed by|bid date)\s*[:\-]?\s*([A-Z][a-z]{2,8}\s+\d{1,2}(?:,\s*\d{4})?|\d{1,2}[\/\-]\d{1,2}(?:[\/\-]\d{2,4})?)/i'),
            'questions' => self::questions($body),
            'has_attachments' => (bool) ($message['has_attachments'] ?? $summary['has_attachments'] ?? false),
        ];
    }

    public static function email(string $value): string
    {
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value, $match) !== 1) {
            return '';
        }

        $email = strtolower($match[0]);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * @return list<string>
     */
    public static function flags(string $text): array
    {
        $flags = [];

        if (preg_match('/\b(ITAR|EAR|CUI|NOFORN|controlled unclassified)\b/i', $text) === 1) {
            $flags[] = '[VERIFY: controlled or export-restricted content]';
        }

        if (preg_match('/\b(price|pricing|quote|bid amount|lead time|final bid)\b/i', $text) === 1) {
            $flags[] = '[VERIFY: pricing, quote, or lead time]';
        }

        if (preg_match('/\b(spec|specification|hardware|finish|rating|fire[- ]rated)\b/i', $text) === 1) {
            $flags[] = '[VERIFY: specs or product details]';
        }

        if (preg_match('/\b(due|deadline|bid date|return(?:ed)? by|needed by)\b/i', $text) === 1) {
            $flags[] = '[VERIFY: bid deadline]';
        }

        if (preg_match('/\b(SAM|CAGE|DLA|C5ISR|cybersecurity survey|contract award)\b/i', $text) === 1) {
            $flags[] = '[VERIFY: government, compliance, or contract matter]';
        }

        if (preg_match('/\[VERIFY:/', $text) === 1 && ! in_array('[VERIFY: draft still needs a human check]', $flags, true)) {
            $flags[] = '[VERIFY: draft still needs a human check]';
        }

        return array_values(array_unique($flags));
    }

    private static function projectName(string $subject, string $body): string
    {
        $clean = trim(preg_replace('/^\s*((re|fw|fwd)\s*:\s*)+/i', '', $subject) ?? $subject);

        if (preg_match('/\b(?:project|job|re)\s*[:\-]\s*(.+)$/i', $clean, $match) === 1) {
            return trim($match[1]);
        }

        if ($clean !== '' && ! preg_match('/\b(introduction|hello|hi|question|rfq|quote)\b/i', $clean)) {
            return $clean;
        }

        return self::firstMatch($body, '/\bproject\s*[:\-]\s*([^\n\.]{3,80})/i');
    }

    /**
     * @return list<string>
     */
    private static function questions(string $body): array
    {
        $questions = [];

        foreach (preg_split('/(?<=[\?\.\!])\s+/', $body) ?: [] as $sentence) {
            $sentence = trim($sentence);

            if ($sentence !== '' && str_ends_with($sentence, '?')) {
                $questions[] = mb_substr($sentence, 0, 240);
            }

            if (count($questions) >= 4) {
                break;
            }
        }

        return $questions;
    }

    private static function firstMatch(string $text, string $pattern): string
    {
        return preg_match($pattern, $text, $match) === 1 ? trim($match[1]) : '';
    }
}
