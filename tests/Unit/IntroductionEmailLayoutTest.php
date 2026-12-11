<?php

use App\Support\IntroductionEmailLayout;
use App\Support\OutboundMailHtml;

test('the introduction email is a restrained card and keeps its placeholders', function () {
    $html = IntroductionEmailLayout::html();

    expect($html)->toContain('data-gateway-mail="letter"')
        ->and($html)->toContain('background:#F4F6F8')
        ->and($html)->toContain('max-width:720px')
        ->and($html)->toContain('INTRODUCTION')
        ->and($html)->not->toContain('QUOTE &amp; SPECIFICATION REQUEST')
        ->and($html)->not->toContain('Gateway_Door_Systems_Logo.png')
        ->and($html)->not->toContain('Commercial, Specialty')
        ->and($html)->toContain('{{contact_first_name}}')
        ->and($html)->toContain('{{sender_name}}')
        ->and($html)->toContain('{{company_name}}')
        ->and($html)->toContain('{{referral_source}}')
        ->and($html)->toContain('{{project_location}}')
        ->and($html)->toContain('{{door_type_summary}}')
        ->and($html)->toContain('{{opening_summary}}')
        ->and($html)->toContain('{{project_name}}')
        ->and($html)->toContain('{{scope_type}}')
        ->and($html)->toContain('{{pricing_return_date}}')
        ->and($html)->toContain('{{sender_phone}}')
        ->and($html)->toContain('{{sender_email}}')
        ->and($html)->not->toContain('(e.g.');
});

test('a sized company logo stays small when the message is prepared', function () {
    $small = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" width="52" alt="Gateway Door Systems">');
    $standard = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems">');

    expect($small)->toContain('width="52"')
        ->and($small)->not->toContain('background:#050505')
        ->and($standard)->toContain('width="220"')
        ->and($standard)->toContain('background:#050505');
});
