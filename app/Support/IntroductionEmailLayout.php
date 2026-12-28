<?php

namespace App\Support;

class IntroductionEmailLayout
{
    public const PROJECT_FALLBACK = 'the referenced commercial/specialty door project';

    public const SCOPE_FALLBACK = 'Commercial & Specialty Door Assemblies (Supply & Installation per Plans)';

    public const PRICING_FALLBACK = 'your requested bid schedule';

    public const SENDER_NAME = 'Ricardo Scarpim';

    public const SENDER_PHONE = '(973) 699-5232';

    public const SENDER_EMAIL = 'ricardo@gateway-ds.com';

    public static function subject(): string
    {
        return 'Pricing for {{project_line}}';
    }

    public static function followUpSubject(): string
    {
        return 'Follow-up on {{project_line}}';
    }

    public static function html(): string
    {
        $text = self::textStyle();
        $cell = self::cellStyle();

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>Introduction</title>
</head>
<body style="margin:0;padding:0;">
<table role="presentation" data-gateway-mail="letter" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
<tr>
<td style="padding:0;{$text}">
<img src="/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems LLC" width="40" style="display:block;width:40px;max-height:40px;height:auto;border:0;">
<p style="margin:16px 0 12px;{$text}">{{greeting}}</p>
<p style="margin:0 0 12px;{$text}">My name is {{sender_name}} with {{company_name}}. {{referral_sentence}}We supply and install commercial and specialty door assemblies, including hollow metal and heavy-duty openings, and we are preparing pricing for {{project_line}}.</p>
<p style="margin:0 0 16px;{$text}">We will confirm the assemblies against the project documents and return pricing by {{pricing_return_date}}.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 16px;">
<tr>
<td width="180" valign="top" style="{$cell}">Contract / Project</td>
<td valign="top" style="{$cell}">{{project_line}}</td>
</tr>
<tr>
<td width="180" valign="top" style="{$cell}">Scope</td>
<td valign="top" style="{$cell}">{{scope_type}}</td>
</tr>
<tr>
<td width="180" valign="top" style="{$cell}">Target Quote Date</td>
<td valign="top" style="{$cell}">{{pricing_return_date}}</td>
</tr>
</table>
{{approved_request_block}}
<p style="margin:0 0 8px;{$text}">Please send or confirm:</p>
<ul style="margin:0 0 16px;padding:0 0 0 18px;{$text}">
<li style="margin:0 0 6px;">Architectural drawings, door and hardware schedules, specifications, and addenda.</li>
<li style="margin:0 0 6px;">Opening details: handing, wall thickness, and frame throat for each opening.</li>
<li style="margin:0 0 6px;">Options and finishes, including vision lites and color or finish requirements.</li>
<li style="margin:0;">Jobsite address, offloading, and target dates for frames and complete assemblies.</li>
</ul>
<p style="margin:0 0 12px;{$text}">Thank you for the opportunity. We will keep you updated as pricing and lead times are confirmed.</p>
<p style="margin:0 0 12px;{$text}">Best regards,</p>
<p style="margin:0;{$text}"><strong>{{sender_name}}</strong><br>{{company_name}}<br>{{sender_phone}}<br>{{sender_email}}</p>
</td>
</tr>
</table>
</body>
</html>
HTML;
    }

    public static function followUpHtml(): string
    {
        $text = self::textStyle();
        $cell = self::cellStyle();

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>Follow-up</title>
</head>
<body style="margin:0;padding:0;">
<table role="presentation" data-gateway-mail="letter" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
<tr>
<td style="padding:0;{$text}">
<img src="/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems LLC" width="40" style="display:block;width:40px;max-height:40px;height:auto;border:0;">
<p style="margin:16px 0 12px;{$text}">{{greeting}}</p>
<p style="margin:0 0 12px;{$text}">I am following up on our introduction for {{project_line}}. {{referral_sentence}}We are still coordinating pricing for the commercial and specialty door assemblies on this project, including hollow metal and heavy-duty openings.</p>
<p style="margin:0 0 16px;{$text}">Please share the documents below so we can confirm the assemblies and return pricing by {{pricing_return_date}}.</p>
{{introduction_sent_block}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 16px;">
<tr>
<td width="180" valign="top" style="{$cell}">Contract / Project</td>
<td valign="top" style="{$cell}">{{project_line}}</td>
</tr>
<tr>
<td width="180" valign="top" style="{$cell}">Scope</td>
<td valign="top" style="{$cell}">{{scope_type}}</td>
</tr>
<tr>
<td width="180" valign="top" style="{$cell}">Target Quote Date</td>
<td valign="top" style="{$cell}">{{pricing_return_date}}</td>
</tr>
</table>
{{approved_request_block}}
<p style="margin:0 0 8px;{$text}">Please send or confirm:</p>
<ul style="margin:0 0 16px;padding:0 0 0 18px;{$text}">
<li style="margin:0 0 6px;">Architectural drawings, door and hardware schedules, specifications, and addenda.</li>
<li style="margin:0 0 6px;">Opening details: handing, wall thickness, and frame throat for each opening.</li>
<li style="margin:0 0 6px;">Options and finishes, including vision lites and color or finish requirements.</li>
<li style="margin:0;">Jobsite address, offloading, and target dates for frames and complete assemblies.</li>
</ul>
<p style="margin:0 0 12px;{$text}">Thank you again for the opportunity. We will keep you updated as pricing and lead times are confirmed.</p>
<p style="margin:0 0 12px;{$text}">Best regards,</p>
<p style="margin:0;{$text}"><strong>{{sender_name}}</strong><br>{{company_name}}<br>{{sender_phone}}<br>{{sender_email}}</p>
</td>
</tr>
</table>
</body>
</html>
HTML;
    }

    public static function introductionSentBlock(mixed $sentAt, ?string $sender): string
    {
        $when = self::sentLabel($sentAt);

        if ($when === null) {
            return '';
        }

        $sender = self::usable($sender);

        if (str_contains($sender, '@')) {
            $sender = '';
        }

        $cell = self::cellStyle();
        $rows = '<tr><td width="180" valign="top" style="'.$cell.'">Introduction sent</td><td valign="top" style="'.$cell.'">'.e($when).'</td></tr>';

        if ($sender !== '') {
            $rows .= '<tr><td width="180" valign="top" style="'.$cell.'">Sent by</td><td valign="top" style="'.$cell.'">'.e($sender).'</td></tr>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 16px;">'.$rows.'</table>';
    }

    /**
     * @param  list<string>  $lines
     */
    public static function approvedRequestBlock(array $lines): string
    {
        $items = [];

        foreach ($lines as $line) {
            $line = trim((string) $line);

            if (self::usable($line) === '') {
                continue;
            }

            $items[] = $line;
        }

        if ($items === []) {
            return '';
        }

        $text = self::textStyle();
        $list = '';

        foreach ($items as $index => $line) {
            $margin = $index === array_key_last($items) ? '0' : '0 0 6px';
            $list .= '<li style="margin:'.$margin.';">'.nl2br(e($line), false).'</li>';
        }

        return '<p style="margin:0 0 8px;'.$text.'">Approved from the request:</p>'
            .'<ul style="margin:0 0 16px;padding:0 0 0 18px;'.$text.'">'.$list.'</ul>';
    }

    public static function placeApprovedRequest(string $html, string $block): string
    {
        if (str_contains($html, '{{approved_request_block}}')) {
            return str_replace('{{approved_request_block}}', $block, $html);
        }

        if ($block === '' || str_contains($html, 'Approved from the request:')) {
            return $html;
        }

        $marker = 'Please send or confirm:';
        $position = strpos($html, $marker);

        if ($position === false) {
            $marker = 'Best regards,';
            $position = strpos($html, $marker);
        }

        if ($position === false) {
            return $html.$block;
        }

        $start = strrpos(substr($html, 0, $position), '<p');

        if ($start === false) {
            return $html.$block;
        }

        return substr($html, 0, $start).$block.substr($html, $start);
    }

    public static function withoutIntroductionSentPlaceholder(string $html): string
    {
        return str_replace(['{{introduction_sent_block}}', '{{approved_request_block}}'], '', $html);
    }

    /**
     * Filled letter values. Missing details become the sendable fallback, never a raw tag.
     *
     * @param  array<string, string|null>  $input
     * @return array<string, string>
     */
    public static function tokens(array $input): array
    {
        $first = self::usable($input['recipient_first_name'] ?? null);
        $email = self::usable($input['recipient_email'] ?? null);
        $referrer = self::usable($input['referrer_name'] ?? null);
        $company = self::usable($input['company_name'] ?? null);

        if ($first === '' || str_contains($first, '@') || ($email !== '' && strcasecmp($first, $email) === 0)) {
            $greeting = 'Hi there,';
        } else {
            $greeting = 'Hi '.$first.',';
        }

        return [
            'greeting' => $greeting,
            'sender_name' => self::senderName($input['sender_name'] ?? null),
            'sender_phone' => self::usable($input['sender_phone'] ?? null) ?: self::SENDER_PHONE,
            'sender_email' => self::senderEmail($input['sender_email'] ?? null),
            'company_name' => $company !== '' ? $company : 'Gateway Door Systems LLC',
            'referrer_name' => $referrer,
            'referral_source' => $referrer,
            'referral_sentence' => $referrer === '' ? '' : 'This project was referred to us by '.$referrer.'. ',
            'project_line' => self::projectLine($input['project_name'] ?? null, $input['project_number'] ?? null, $input['location'] ?? null),
            'scope_type' => self::usable($input['scope_type'] ?? null) ?: self::SCOPE_FALLBACK,
            'pricing_return_date' => self::usable($input['pricing_return_date'] ?? null) ?: self::PRICING_FALLBACK,
        ];
    }

    public static function finish(string $html, string $referrerName): string
    {
        $html = self::withoutIntroductionSentPlaceholder($html);

        if (trim($referrerName) === '') {
            $html = preg_replace('/<tr\b[^>]*\bdata-referral-row="1"[^>]*>.*?<\/tr>/is', '', $html) ?? $html;
        }

        $html = preg_replace('/Hi\s+[^<\s,]*@[^<\s,]*,/i', 'Hi there,', $html) ?? $html;
        $html = preg_replace('/Hi\s+,/i', 'Hi there,', $html) ?? $html;

        return $html;
    }

    public static function projectLine(?string $name, ?string $number, ?string $location): string
    {
        $name = self::usable($name);
        $number = self::usable($number);
        $location = self::usable($location);

        if ($name === '') {
            $name = self::PROJECT_FALLBACK;
        }

        $line = $name;

        if ($number !== '' && ! str_contains(mb_strtolower($line), mb_strtolower($number))) {
            $line = trim($line.' '.$number);
        }

        if ($location !== '' && ! str_contains(mb_strtolower($line), mb_strtolower($location))) {
            $line .= ' – '.$location;
        }

        return trim($line, " \t-–—");
    }

    private static function senderName(?string $name): string
    {
        $name = self::usable($name);

        if ($name === '' || str_contains($name, '@')) {
            return self::SENDER_NAME;
        }

        return $name;
    }

    private static function senderEmail(?string $email): string
    {
        $email = self::usable($email);
        $lower = strtolower($email);

        if ($email === '' || str_contains($lower, 'hotmail.com') || str_contains($lower, 'rscarpimbra@')) {
            return self::SENDER_EMAIL;
        }

        return $email;
    }

    private static function usable(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $lower = strtolower($value);

        if (in_array($lower, ['tbd', 'n/a', 'na', 'none', 'null', 'undefined', '-', '—'], true)) {
            return '';
        }

        if (preg_match('/^\{\{[^{}]+\}\}$/', $value) === 1) {
            return '';
        }

        return $value;
    }

    private static function textStyle(): string
    {
        return 'font-family:Arial, Helvetica, sans-serif;font-size:14px;line-height:1.5;color:#1f2328;';
    }

    private static function cellStyle(): string
    {
        return 'border:1px solid #d0d7de;padding:6px 10px;'.self::textStyle();
    }

    private static function sentLabel(mixed $sentAt): ?string
    {
        if ($sentAt instanceof \DateTimeInterface) {
            return $sentAt->format('M j, Y').' · '.$sentAt->format('g:i A');
        }

        $raw = self::usable(is_scalar($sentAt) ? (string) $sentAt : null);

        if ($raw === '') {
            return null;
        }

        try {
            $date = \Illuminate\Support\Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }

        $label = $date->format('M j, Y');

        if (preg_match('/\d{1,2}:\d{2}/', $raw) === 1) {
            $label .= ' · '.$date->format('g:i A');
        }

        return $label;
    }
}
