<?php

use App\Support\MailHtmlSanitizer;

test('mail html sanitizer strips scripts and blocks external images by default', function () {
    $html = MailHtmlSanitizer::sanitize('<p>Hello</p><script>alert(1)</script><img src="https://evil.test/pixel.gif">');

    expect($html)
        ->toContain('<p>Hello</p>')
        ->not->toContain('<script')
        ->toContain('data-blocked-src="https://evil.test/pixel.gif"')
        ->toContain('src=""')
        ->and(MailHtmlSanitizer::hasBlockedImages($html))->toBeTrue();

    $loaded = MailHtmlSanitizer::sanitize('<img src="https://cdn.example/logo.png">', true);

    expect($loaded)->toContain('https://cdn.example/logo.png')
        ->and(MailHtmlSanitizer::hasBlockedImages($loaded))->toBeFalse();
});
