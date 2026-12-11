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
        ->and($html)->toContain('{{greeting}}')
        ->and($html)->toContain('{{sender_name}}')
        ->and($html)->toContain('{{company_name}}')
        ->and($html)->toContain('{{referral_sentence}}')
        ->and($html)->toContain('{{project_line}}')
        ->and($html)->toContain('{{referrer_name}}')
        ->and($html)->toContain('{{scope_type}}')
        ->and($html)->toContain('{{pricing_return_date}}')
        ->and($html)->toContain('{{sender_phone}}')
        ->and($html)->toContain('{{sender_email}}')
        ->and($html)->toContain('data-referral-row="1"')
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

test('a sized company logo stays small when the message is prepared', function () {
    $small = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" width="52" alt="Gateway Door Systems">');
    $standard = OutboundMailHtml::prepare('<img src="https://example.test/images/Gateway_Door_Systems_Logo.png" alt="Gateway Door Systems">');

    expect($small)->toContain('width="52"')
        ->and($small)->not->toContain('background:#050505')
        ->and($standard)->toContain('width="220"')
        ->and($standard)->toContain('background:#050505');
});
