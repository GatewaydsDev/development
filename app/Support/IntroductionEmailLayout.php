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

    public static function html(): string
    {
        $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

        return <<<HTML
<!DOCTYPE html>
<html lang="en" data-gateway-mail="letter">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>Introduction</title>
</head>
<body style="margin:0;padding:0;background:#F4F6F8;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F4F6F8;border-collapse:collapse;">
<tr>
<td align="center" style="padding:40px 24px;">
<table role="presentation" data-gateway-mail="letter" width="720" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:720px;background:#FFFFFF;border:1px solid #E2E8F0;border-radius:8px;border-collapse:collapse;">
<tr>
<td style="padding:44px 56px 0 56px;font-family:{$font};font-size:12px;line-height:1.4;letter-spacing:0.14em;color:#64748B;font-weight:600;">
INTRODUCTION
</td>
</tr>
<tr>
<td style="padding:18px 56px 0 56px;">
<table role="presentation" width="72" cellpadding="0" cellspacing="0" border="0"><tr><td style="height:3px;line-height:3px;font-size:0;background:#0F2744;">&nbsp;</td></tr></table>
</td>
</tr>
<tr>
<td style="padding:32px 56px 0 56px;font-family:{$font};font-size:17px;line-height:1.7;color:#1E293B;">
<p style="margin:0 0 20px;">{{greeting}}</p>
<p style="margin:0 0 20px;">My name is {{sender_name}} with {{company_name}}. {{referral_sentence}}We supply and install commercial and specialty door assemblies, including hollow metal and heavy-duty openings, and we are preparing pricing for {{project_line}}.</p>
<p style="margin:0;">We will confirm the assemblies against the project documents and return pricing by {{pricing_return_date}}.</p>
</td>
</tr>
<tr>
<td style="padding:32px 56px 0 56px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;border-collapse:separate;">
<tr>
<td colspan="2" style="padding:22px 28px 4px 28px;font-family:{$font};font-size:12px;line-height:1.4;letter-spacing:0.12em;font-weight:600;color:#64748B;">PROJECT SUMMARY</td>
</tr>
<tr>
<td width="168" valign="top" style="padding:14px 16px 14px 28px;font-family:{$font};font-size:14px;line-height:1.5;color:#64748B;">Project</td>
<td valign="top" style="padding:14px 28px 14px 0;font-family:{$font};font-size:16px;line-height:1.5;color:#1E293B;font-weight:600;">{{project_line}}</td>
</tr>
<tr data-referral-row="1">
<td width="168" valign="top" style="padding:14px 16px 14px 28px;font-family:{$font};font-size:14px;line-height:1.5;color:#64748B;">Referred by</td>
<td valign="top" style="padding:14px 28px 14px 0;font-family:{$font};font-size:16px;line-height:1.5;color:#1E293B;">{{referrer_name}}</td>
</tr>
<tr>
<td width="168" valign="top" style="padding:14px 16px 14px 28px;font-family:{$font};font-size:14px;line-height:1.5;color:#64748B;">Scope</td>
<td valign="top" style="padding:14px 28px 14px 0;font-family:{$font};font-size:16px;line-height:1.5;color:#1E293B;">{{scope_type}}</td>
</tr>
<tr>
<td width="168" valign="top" style="padding:14px 16px 22px 28px;font-family:{$font};font-size:14px;line-height:1.5;color:#64748B;">Pricing needed</td>
<td valign="top" style="padding:14px 28px 22px 0;font-family:{$font};font-size:16px;line-height:1.5;color:#1E293B;">{{pricing_return_date}}</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:32px 56px 0 56px;font-family:{$font};font-size:17px;line-height:1.7;color:#1E293B;">
<p style="margin:0 0 8px;">Please send or confirm:</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td valign="top" style="padding:12px 0;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;"><span style="color:#0F2744;font-weight:700;">•</span>&nbsp;&nbsp;Architectural drawings, door and hardware schedules, specifications, and addenda.</td>
</tr>
<tr>
<td valign="top" style="padding:12px 0;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;"><span style="color:#0F2744;font-weight:700;">•</span>&nbsp;&nbsp;Opening details: handing, wall thickness, and frame throat for each opening.</td>
</tr>
<tr>
<td valign="top" style="padding:12px 0;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;"><span style="color:#0F2744;font-weight:700;">•</span>&nbsp;&nbsp;Options and finishes, including vision lites and color or finish requirements.</td>
</tr>
<tr>
<td valign="top" style="padding:12px 0;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;"><span style="color:#0F2744;font-weight:700;">•</span>&nbsp;&nbsp;Jobsite address, offloading, and target dates for frames and complete assemblies.</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:28px 56px 0 56px;font-family:{$font};font-size:17px;line-height:1.7;color:#1E293B;">
<p style="margin:0 0 20px;">Thank you for the opportunity. We will keep you updated as pricing and lead times are confirmed.</p>
<p style="margin:0;">Best regards,</p>
</td>
</tr>
<tr>
<td style="padding:24px 56px 48px 56px;font-family:{$font};">
<p style="margin:0;font-size:17px;line-height:1.5;color:#1E293B;font-weight:700;">{{sender_name}}</p>
<p style="margin:6px 0 0;font-size:16px;line-height:1.5;color:#1E293B;">{{company_name}}</p>
<p style="margin:16px 0 0;font-size:15px;line-height:1.7;color:#64748B;">{{sender_phone}}</p>
<p style="margin:0;font-size:15px;line-height:1.7;color:#64748B;">{{sender_email}}</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
HTML;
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

        if (in_array($lower, ['tbd', 'n/a', 'na', 'none', '-', '—'], true)) {
            return '';
        }

        if (preg_match('/^\{\{[^{}]+\}\}$/', $value) === 1) {
            return '';
        }

        return $value;
    }
}
