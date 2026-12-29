<?php

use App\Support\MailboxAiContext;

test('mailbox ai context splits the current message from the previous reply', function () {
    $split = MailboxAiContext::splitBodies(implode("\n", [
        'Please send the job address for freight.',
        '',
        'On Monday, Larry wrote:',
        'We can quote the overhead doors after sizes are confirmed.',
    ]));

    expect($split['current'])->toContain('job address')
        ->and($split['previous'])->toContain('Larry wrote')
        ->and($split['previous'])->toContain('overhead doors');
});

test('mailbox ai context detects rfq numbers door specs and contacts', function () {
    $detected = MailboxAiContext::detect([
        'from' => 'Lori Nenstiel <lori@example.com>',
        'to' => ['Ricardo Scarpim <ricardo@gateway-ds.com>'],
        'cc' => ['Fred Deisher <fred@example.com>'],
        'subject' => 'FW: GDS RFQ 1228-03 | Three overhead door packages',
        'body' => 'Please quote Cornell coiling and Clopay sectional doors for the wash-bay. Nick Yinger asked for lead times.',
    ]);

    expect($detected['rfq_numbers'])->not->toBeEmpty()
        ->and(implode(' ', $detected['rfq_numbers']))->toContain('1228-03')
        ->and($detected['specs'])->toContain('overhead door')
        ->and($detected['specs'])->toContain('cornell')
        ->and($detected['specs'])->toContain('clopay')
        ->and($detected['specs'])->toContain('wash-bay')
        ->and($detected['contacts'])->toContain('Lori Nenstiel')
        ->and($detected['contacts'])->toContain('Nick Yinger');
});
