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
<td align="center" style="padding:32px 16px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#FFFFFF;border:1px solid #E2E8F0;border-radius:8px;border-collapse:collapse;">
<tr>
<td style="padding:28px 36px 0 36px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td valign="middle" width="64" style="vertical-align:middle;">
<img src="/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems" width="52" height="52" style="display:block;width:52px;height:52px;border:0;">
</td>
<td valign="middle" align="right" style="vertical-align:middle;text-align:right;font-family:{$font};font-size:11px;line-height:1.4;letter-spacing:0.08em;color:#64748B;font-weight:600;">
QUOTE &amp; SPECIFICATION REQUEST
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:16px 36px 0 36px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="height:3px;line-height:3px;font-size:0;background:#0F2744;">&nbsp;</td></tr></table>
</td>
</tr>
<tr>
<td style="padding:28px 36px 0 36px;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;">
<p style="margin:0 0 16px;">Hi {{contact_first_name}},</p>
<p style="margin:0 0 16px;">My name is {{sender_name}} with {{company_name}}. {{referral_source}} referred your {{project_location}} {{door_type_summary}} request to us. We supply commercial and specialty door assemblies, and we include installation when the project requires it.</p>
<p style="margin:0;">We are coordinating manufacturer pricing for {{opening_summary}}.</p>
</td>
</tr>
<tr>
<td style="padding:24px 36px 0 36px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-left:3px solid #0F2744;border-collapse:collapse;">
<tr>
<td style="padding:16px 18px;font-family:{$font};">
<p style="margin:0 0 10px;font-size:11px;line-height:1.4;letter-spacing:0.06em;font-weight:600;color:#64748B;">PROJECT SUMMARY</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td width="168" valign="top" style="padding:5px 12px 5px 0;font-family:{$font};font-size:13px;line-height:1.5;color:#64748B;">Project / Contract</td>
<td valign="top" style="padding:5px 0;font-family:{$font};font-size:14px;line-height:1.5;color:#1E293B;font-weight:600;">{{project_name}}</td>
</tr>
<tr>
<td width="168" valign="top" style="padding:5px 12px 5px 0;font-family:{$font};font-size:13px;line-height:1.5;color:#64748B;">Referred by</td>
<td valign="top" style="padding:5px 0;font-family:{$font};font-size:14px;line-height:1.5;color:#1E293B;">{{referral_source}}</td>
</tr>
<tr>
<td width="168" valign="top" style="padding:5px 12px 5px 0;font-family:{$font};font-size:13px;line-height:1.5;color:#64748B;">Scope</td>
<td valign="top" style="padding:5px 0;font-family:{$font};font-size:14px;line-height:1.5;color:#1E293B;">{{scope_type}}</td>
</tr>
<tr>
<td width="168" valign="top" style="padding:5px 12px 5px 0;font-family:{$font};font-size:13px;line-height:1.5;color:#64748B;">Expected pricing date</td>
<td valign="top" style="padding:5px 0;font-family:{$font};font-size:14px;line-height:1.5;color:#1E293B;">{{pricing_return_date}}</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:24px 36px 0 36px;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;">
<p style="margin:0 0 14px;">To help us confirm exact specifications and meet your schedule, please share or confirm:</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td valign="top" style="padding:8px 0;border-top:1px solid #E2E8F0;font-family:{$font};font-size:15px;line-height:1.6;color:#1E293B;"><strong>Drawings &amp; addenda.</strong> Architectural drawings, door and hardware schedules, specifications, and addendums.</td>
</tr>
<tr>
<td valign="top" style="padding:8px 0;border-top:1px solid #E2E8F0;font-family:{$font};font-size:15px;line-height:1.6;color:#1E293B;"><strong>Opening details.</strong> Handing, wall thickness, and frame throat for each opening.</td>
</tr>
<tr>
<td valign="top" style="padding:8px 0;border-top:1px solid #E2E8F0;font-family:{$font};font-size:15px;line-height:1.6;color:#1E293B;"><strong>Options &amp; finishes.</strong> Vision-lite preferences and color or finish requirements.</td>
</tr>
<tr>
<td valign="top" style="padding:8px 0;border-top:1px solid #E2E8F0;border-bottom:1px solid #E2E8F0;font-family:{$font};font-size:15px;line-height:1.6;color:#1E293B;"><strong>Delivery &amp; schedule.</strong> Jobsite address, offloading, and target dates for frames and complete assemblies.</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:24px 36px 0 36px;font-family:{$font};font-size:16px;line-height:1.6;color:#1E293B;">
<p style="margin:0 0 16px;">Thank you for the opportunity. We will keep you updated as pricing and lead times are confirmed.</p>
<p style="margin:0;">Best regards,</p>
</td>
</tr>
<tr>
<td style="padding:14px 36px 0 36px;font-family:{$font};">
<p style="margin:0;font-size:16px;line-height:1.5;color:#1E293B;font-weight:700;">{{sender_name}}</p>
<p style="margin:2px 0 0;font-size:14px;line-height:1.5;color:#1E293B;">{{company_name}}</p>
<p style="margin:8px 0 0;font-size:14px;line-height:1.5;color:#64748B;">{{sender_phone}}</p>
<p style="margin:0;font-size:14px;line-height:1.5;color:#64748B;">{{sender_email}}</p>
</td>
</tr>
<tr>
<td style="padding:28px 36px 32px 36px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td style="border-top:1px solid #E2E8F0;padding-top:16px;font-family:{$font};font-size:12px;line-height:1.5;color:#64748B;">
Commercial, Specialty &amp; Security Door Assemblies<br>
This message is for the recipient named above and may contain project information for estimation only.
</td>
</tr>
</table>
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
