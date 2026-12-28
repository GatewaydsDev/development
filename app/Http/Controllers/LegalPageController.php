<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LegalPageController extends Controller
{
    public const COMPANY = 'Gateway Door Systems LLC';

    public const SMS_STATEMENT = 'We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.';

    public function privacy(): Response
    {
        return Inertia::render('Legal/PrivacyPolicy', [
            'title' => 'Privacy Policy',
            'company' => self::COMPANY,
            'smsStatement' => self::SMS_STATEMENT,
            'sections' => [
                [
                    'heading' => 'Who this policy covers',
                    'body' => self::COMPANY.' operates this website and the account workspace at gateway-ds.com. This policy explains what personal data and account data we collect, including mobile phone numbers used for two-factor authentication, and how that data is collected, used, and protected.',
                ],
                [
                    'heading' => 'Personal data and account data we collect',
                    'body' => 'We collect the name, email address, and job details on an account, the password you choose, and the mobile phone number you enter when you opt in to text-message sign-in codes. We also collect authentication data such as the time of a sign-in, the method used to sign in, and whether a one-time verification code was requested or confirmed. Records you create in the workspace, such as project and contact details, are stored with the account that created them.',
                ],
                [
                    'heading' => 'How that data is collected',
                    'body' => 'Account data is collected when an administrator creates an account and when you update your profile. A mobile phone number is collected only when you enter it and check the box agreeing to receive one-time two-factor authentication login codes from '.self::COMPANY.'. Authentication data is collected when you sign in or request a verification code.',
                ],
                [
                    'heading' => 'How that data is used',
                    'body' => 'We use this data to operate your account, to confirm it is you, and to send one-time two-factor authentication login verification codes by email or, when you have opted in, by text message. Message frequency for those texts depends on your login activity. We do not use SMS opt-in data for marketing.',
                ],
                [
                    'heading' => 'How that data is protected',
                    'body' => 'Access to account data is limited to people who need it to operate the workspace. Passwords are stored as a hash. Mobile phone numbers used for sign-in codes are stored in protected form and are used to deliver those codes. Sign-in codes expire after a short time, and a code can be used only for that sign-in attempt.',
                ],
            ],
        ]);
    }

    public function smsOptIn(): Response
    {
        return Inertia::render('Legal/SmsOptIn', [
            'title' => 'SMS 2FA enrollment',
            'company' => self::COMPANY,
            'imageUrl' => asset('images/sms-2fa-enrollment.png'),
            'privacyUrl' => route('privacy-policy'),
            'termsUrl' => route('terms-and-conditions'),
        ]);
    }

    public function terms(): Response
    {
        return Inertia::render('Legal/Terms', [
            'title' => 'Terms & Conditions',
            'company' => self::COMPANY,
            'intro' => 'These terms cover use of the '.self::COMPANY.' website and account workspace. SMS consent is optional. It applies only to one-time two-factor authentication login codes and is separate from these terms and from any marketing message.',
            'smsHeading' => 'SMS Terms',
            'smsTerms' => [
                'This SMS program is used for one-time Two-Factor Authentication (2FA) login verification codes.',
                'Message frequency depends on user login/2FA activity.',
                'Message and data rates may apply.',
                'Reply STOP to opt out at any time, and reply HELP for help or support contact information.',
            ],
            'privacyUrl' => route('privacy-policy'),
            'termsUrl' => route('terms-and-conditions'),
        ]);
    }
}
