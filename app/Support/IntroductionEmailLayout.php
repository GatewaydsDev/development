<?php

namespace App\Support;

class IntroductionEmailLayout
{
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
<td style="padding:36px 56px 0 56px;font-family:{$font};font-size:17px;line-height:1.75;color:#1E293B;">
<p style="margin:0 0 22px;">Hi {{contact_first_name}},</p>
<p style="margin:0 0 22px;">My name is {{sender_name}} with {{company_name}}. {{referral_source}} referred your {{project_location}} {{door_type_summary}} request to us.</p>
<p style="margin:0;">We supply commercial and specialty door assemblies, and we include installation when the project requires it. We are coordinating manufacturer pricing for {{opening_summary}}.</p>
</td>
</tr>
<tr>
<td style="padding:40px 56px 0 56px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;border-collapse:separate;">
<tr>
<td style="padding:28px 32px 8px 32px;font-family:{$font};font-size:12px;line-height:1.4;letter-spacing:0.12em;font-weight:600;color:#64748B;">PROJECT SUMMARY</td>
</tr>
<tr>
<td style="padding:8px 32px 28px 32px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td width="50%" valign="top" style="padding:16px 24px 16px 0;font-family:{$font};">
<p style="margin:0 0 6px;font-size:13px;line-height:1.4;color:#64748B;">Project / Contract</p>
<p style="margin:0;font-size:16px;line-height:1.5;color:#1E293B;font-weight:600;">{{project_name}}</p>
</td>
<td width="50%" valign="top" style="padding:16px 0 16px 24px;font-family:{$font};">
<p style="margin:0 0 6px;font-size:13px;line-height:1.4;color:#64748B;">Referred by</p>
<p style="margin:0;font-size:16px;line-height:1.5;color:#1E293B;">{{referral_source}}</p>
</td>
</tr>
<tr>
<td width="50%" valign="top" style="padding:16px 24px 0 0;font-family:{$font};">
<p style="margin:0 0 6px;font-size:13px;line-height:1.4;color:#64748B;">Scope</p>
<p style="margin:0;font-size:16px;line-height:1.5;color:#1E293B;">{{scope_type}}</p>
</td>
<td width="50%" valign="top" style="padding:16px 0 0 24px;font-family:{$font};">
<p style="margin:0 0 6px;font-size:13px;line-height:1.4;color:#64748B;">Expected pricing date</p>
<p style="margin:0;font-size:16px;line-height:1.5;color:#1E293B;">{{pricing_return_date}}</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:40px 56px 0 56px;font-family:{$font};font-size:17px;line-height:1.75;color:#1E293B;">
<p style="margin:0 0 8px;">To confirm specifications and meet your schedule, please share:</p>
</td>
</tr>
<tr>
<td style="padding:8px 56px 0 56px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td width="50%" valign="top" style="padding:20px 28px 8px 0;font-family:{$font};">
<p style="margin:0 0 6px;font-size:16px;line-height:1.5;color:#0F2744;font-weight:700;">Drawings &amp; addenda</p>
<p style="margin:0;font-size:15px;line-height:1.65;color:#1E293B;">Architectural drawings, door and hardware schedules, specifications, and addendums.</p>
</td>
<td width="50%" valign="top" style="padding:20px 0 8px 28px;font-family:{$font};">
<p style="margin:0 0 6px;font-size:16px;line-height:1.5;color:#0F2744;font-weight:700;">Opening details</p>
<p style="margin:0;font-size:15px;line-height:1.65;color:#1E293B;">Handing, wall thickness, and frame throat for each opening.</p>
</td>
</tr>
<tr>
<td width="50%" valign="top" style="padding:24px 28px 0 0;font-family:{$font};">
<p style="margin:0 0 6px;font-size:16px;line-height:1.5;color:#0F2744;font-weight:700;">Options &amp; finishes</p>
<p style="margin:0;font-size:15px;line-height:1.65;color:#1E293B;">Vision-lite preferences and color or finish requirements.</p>
</td>
<td width="50%" valign="top" style="padding:24px 0 0 28px;font-family:{$font};">
<p style="margin:0 0 6px;font-size:16px;line-height:1.5;color:#0F2744;font-weight:700;">Delivery &amp; schedule</p>
<p style="margin:0;font-size:15px;line-height:1.65;color:#1E293B;">Jobsite address, offloading, and target dates for frames and complete assemblies.</p>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:40px 56px 0 56px;font-family:{$font};font-size:17px;line-height:1.75;color:#1E293B;">
<p style="margin:0 0 22px;">Thank you for the opportunity. We will keep you updated as pricing and lead times are confirmed.</p>
<p style="margin:0;">Best regards,</p>
</td>
</tr>
<tr>
<td style="padding:28px 56px 48px 56px;font-family:{$font};">
<p style="margin:0;font-size:17px;line-height:1.5;color:#1E293B;font-weight:700;">{{sender_name}}</p>
<p style="margin:6px 0 0;font-size:16px;line-height:1.5;color:#1E293B;">{{company_name}}</p>
<p style="margin:18px 0 0;font-size:15px;line-height:1.7;color:#64748B;">{{sender_phone}}</p>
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
}
