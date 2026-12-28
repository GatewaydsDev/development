<?php

use App\Http\Controllers\LegalPageController;
use Inertia\Testing\AssertableInertia as Assert;

test('the privacy policy is public and includes the sms statement', function () {
    $this->get('/privacy-policy')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Legal/PrivacyPolicy')
            ->where('title', 'Privacy Policy')
            ->where('company', 'Gateway Door Systems LLC')
            ->where('smsStatement', LegalPageController::SMS_STATEMENT)
            ->where('smsStatement', 'We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.'));
});

test('the sms opt-in enrollment page is public and shows the enrollment image', function () {
    $this->get('/sms-opt-in')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Legal/SmsOptIn')
            ->where('title', 'SMS 2FA enrollment')
            ->where('company', 'Gateway Door Systems LLC')
            ->where('imageUrl', asset('images/sms-2fa-enrollment.png')));

    expect(public_path('images/sms-2fa-enrollment.png'))->toBeFile();
});

test('the terms page is public and includes the sms terms', function () {
    $this->get('/terms-and-conditions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Terms')
            ->where('title', 'Terms & Conditions')
            ->where('company', 'Gateway Door Systems LLC')
            ->where('smsHeading', 'SMS Terms')
            ->where('smsTerms', [
                'This SMS program is used for one-time Two-Factor Authentication (2FA) login verification codes.',
                'Message frequency depends on user login/2FA activity.',
                'Message and data rates may apply.',
                'Reply STOP to opt out at any time, and reply HELP for help or support contact information.',
            ])
            ->where('privacyUrl', route('privacy-policy'))
            ->where('termsUrl', route('terms-and-conditions')));
});
