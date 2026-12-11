<?php

use App\Support\IntroductionEmailLayout;
use App\Support\OutboundMailHtml;

test('the introduction email is a restrained card and keeps its placeholders', function () {
    $html = IntroductionEmailLayout::html();

    expect($html)->toContain('data-gateway-mail="letter"')
        ->and($html)->toContain('Arial, Helvetica, sans-serif')
        ->and($html)->toContain('font-size:14px')
        ->and($html)->toContain('color:#1f2328')
        ->and($html)->toContain('alt="Gateway Door Systems LLC"')
        ->and($html)->toContain('width="40"')
        ->and($html)->toContain('max-height:40px')
        ->and($html)->toContain('Gateway_Door_Systems_Logo.png')
        ->and($html)->toContain('Contract / Project')
        ->and($html)->toContain('Target Quote Date')
        ->and($html)->toContain('border:1px solid #d0d7de')
        ->and($html)->toContain('padding:6px 10px')
        ->and($html)->not->toContain('background:#F4F6F8')
        ->and($html)->not->toContain('border-radius')
        ->and($html)->not->toContain('QUOTE &amp; SPECIFICATION REQUEST')
        ->and($html)->not->toContain('Commercial, Specialty')
        ->and($html)->toContain('{{greeting}}')
        ->and($html)->toContain('{{sender_name}}')
        ->and($html)->toContain('{{company_name}}')
        ->and($html)->toContain('{{referral_sentence}}')
        ->and($html)->toContain('{{project_line}}')
        ->and($html)->toContain('{{scope_type}}')
        ->and($html)->toContain('{{pricing_return_date}}')
        ->and($html)->toContain('{{sender_phone}}')
        ->and($html)->toContain('{{sender_email}}')
        ->and($html)->not->toContain('(e.g.');
});

test('missing introduction details become sendable text', function () {
    $tokens = IntroductionEmailLayout::tokens([
        'recipient_first_name' => 'ada@lopez.test',
        'recipient_email' => 'ada@lopez.test',
        'referrer_name' => '',
        'project_name' => '',
        'project_number' => '',
        'location' => '',
        'scope_type' => 'TBD',
        'pricing_return_date' => 'N/A',
        'sender_name' => '',
        'sender_phone' => '',
        'sender_email' => 'rscarpimbra@hotmail.com',
        'company_name' => '',
    ]);
    $html = IntroductionEmailLayout::html();

    foreach ($tokens as $key => $value) {
        $html = str_replace('{{'.$key.'}}', e($value), $html);
    }

    $html = IntroductionEmailLayout::finish($html, $tokens['referrer_name']);

    expect($html)->not->toContain('{{')
        ->and($html)->toContain('Hi there,')
        ->and($html)->not->toContain('ada@lopez.test')
        ->and($html)->not->toContain('hotmail.com')
        ->and($html)->toContain('Ricardo Scarpim')
        ->and($html)->toContain('(973) 699-5232')
        ->and($html)->toContain('ricardo@gateway-ds.com')
        ->and($html)->toContain('Gateway Door Systems LLC')
        ->and($html)->toContain(IntroductionEmailLayout::PROJECT_FALLBACK)
        ->and($html)->toContain('Commercial &amp; Specialty Door Assemblies (Supply &amp; Installation per Plans)')
        ->and($html)->toContain('your requested bid schedule')
        ->and($html)->not->toContain('data-referral-row')
        ->and($html)->not->toContain('TBD')
        ->and($html)->not->toContain('N/A');
});

test('a known project and referral stay in the introduction letter', function () {
    $tokens = IntroductionEmailLayout::tokens([
        'recipient_first_name' => 'Ada',
        'recipient_email' => 'ada@lopez.test',
        'referrer_name' => 'Melissa Kern',
        'project_name' => 'NYCDEP CSO-GC-SFS-OH-CP3',
        'project_number' => '',
        'location' => 'Gowanus Canal',
        'scope_type' => 'Hollow metal doors',
        'pricing_return_date' => 'March 3, 2026',
        'sender_name' => 'Ricardo Scarpim',
        'sender_phone' => '(973) 699-5232',
        'sender_email' => 'ricardo@gateway-ds.com',
        'company_name' => 'Harbor Doors LLC',
    ]);

    expect($tokens['greeting'])->toBe('Hi Ada,')
        ->and($tokens['project_line'])->toBe('NYCDEP CSO-GC-SFS-OH-CP3 – Gowanus Canal')
        ->and($tokens['referral_sentence'])->toBe('This project was referred to us by Melissa Kern. ')
        ->and($tokens['scope_type'])->toBe('Hollow metal doors')
        ->and($tokens['pricing_return_date'])->toBe('March 3, 2026')
        ->and($tokens['company_name'])->toBe('Harbor Doors LLC');

    $html = IntroductionEmailLayout::finish('<tr data-referral-row="1"><td>Melissa Kern</td></tr>', 'Melissa Kern');

    expect($html)->toContain('Melissa Kern');
});

test('the follow-up email uses the introduction layout and omits an unsent introduction', function () {
    $html = IntroductionEmailLayout::followUpHtml();
    $introduction = IntroductionEmailLayout::html();

    expect($html)->toContain('data-gateway-mail="letter"')
        ->and($html)->toContain('Arial, Helvetica, sans-serif')
        ->and($html)->toContain('font-size:14px')
        ->and($html)->toContain('border:1px solid #d0d7de')
        ->and($html)->toContain('padding:6px 10px')
        ->and($html)->toContain('width="40"')
        ->and($html)->toContain('{{introduction_sent_block}}')
        ->and($html)->toContain('Contract / Project')
        ->and($introduction)->toContain('border:1px solid #d0d7de;padding:6px 10px;font-family:Arial, Helvetica, sans-serif;font-size:14px;line-height:1.5;color:#1f2328;');

    $withSender = IntroductionEmailLayout::introductionSentBlock('2026-12-11 13:55:00', 'Melissa Kern');
    $dateOnly = IntroductionEmailLayout::introductionSentBlock('2026-12-11', '   ');
    $missing = IntroductionEmailLayout::introductionSentBlock(null, 'Melissa Kern');
    $emailSender = IntroductionEmailLayout::introductionSentBlock('2026-12-11 13:55:00', 'melissa@kern.test');

    expect($withSender)->toContain('Introduction sent')
        ->and($withSender)->toContain('Dec 11, 2026 · 1:55 PM')
        ->and($withSender)->toContain('Sent by')
        ->and($withSender)->toContain('Melissa Kern')
        ->and($withSender)->toContain('border:1px solid #d0d7de')
        ->and($dateOnly)->toContain('Dec 11, 2026')
        ->and($dateOnly)->not->toContain('·')
        ->and($dateOnly)->not->toContain('Sent by')
        ->and($missing)->toBe('')
        ->and($emailSender)->not->toContain('Sent by')
        ->and($emailSender)->not->toContain('melissa@kern.test')
        ->and(IntroductionEmailLayout::withoutIntroductionSentPlaceholder($html))->not->toContain('{{introduction_sent_block}}')
        ->and($html)->toContain('{{approved_request_block}}')
        ->and(IntroductionEmailLayout::approvedRequestBlock([]))->toBe('')
        ->and(IntroductionEmailLayout::approvedRequestBlock(['8 metal door assemblies <script>']))->toContain('Approved from the request:')
        ->and(IntroductionEmailLayout::approvedRequestBlock(['8 metal door assemblies <script>']))->toContain('8 metal door assemblies &lt;script&gt;')
        ->and(IntroductionEmailLayout::approvedRequestBlock(['8 metal door assemblies <script>']))->not->toContain('<script>');
});

test('a sized company logo stays small when the message is prepared', function () {
    $small = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" width="52" alt="Gateway Door Systems">');
    $letter = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems LLC" width="40" style="max-height:40px;">');
    $standard = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems">');

    expect($small)->toContain('width="52"')
        ->and($small)->not->toContain('background:#050505')
        ->and($letter)->toContain('width="40"')
        ->and($letter)->toContain('alt="Gateway Door Systems LLC"')
        ->and($letter)->toContain('max-height:40px')
        ->and($letter)->not->toContain('background:#050505')
        ->and($standard)->toContain('width="220"')
        ->and($standard)->toContain('background:#050505');
});
