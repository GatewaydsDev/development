<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>2-factor</title>
</head>
<body style="margin: 0; background: #f3f4f6; color: #111827; font-family: Arial, Helvetica, sans-serif; line-height: 1.5;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background: #f3f4f6; margin: 0; padding: 24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width: 620px; overflow: hidden; border-radius: 16px; background: #ffffff; border: 1px solid #e5e7eb;">
                    <tr>
                        <td style="padding: 28px 32px 18px;">
                            <p style="margin: 0 0 8px; color: #047857; font-size: 13px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;">
                                Gateway Door Systems 2 Factor
                            </p>
                            <h1 style="margin: 0; color: #111827; font-size: 24px; line-height: 1.25;">
                                2-factor sign-in code
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 0 32px 28px;">
                            <p style="margin: 0 0 16px; color: #374151; font-size: 15px;">
                                Your Gateway sign-in code is <strong>{{ $code }}</strong>.
                            </p>
                            <p style="margin: 0; color: #374151; font-size: 15px;">
                                It expires in 10 minutes and can only be used once. If you did not try to sign in, you can ignore this message.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="border-top: 1px solid #e5e7eb; padding: 18px 32px; color: #6b7280; font-size: 12px;">
                            This message was sent by Gateway Door Systems 2 Factor from {{ $fromEmail }}.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
