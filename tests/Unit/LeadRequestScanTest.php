<?php

use App\Support\LeadRequestScan;

test('a request keeps the full sentence instead of the shorter words inside it', function () {
    $found = collect(LeadRequestScan::findings(
        '<p>Need your prices for blast doors and a hollow metal frame.</p>',
    ))->pluck('term');

    expect($found->all())->toBe([
        'Need your prices for blast doors and a hollow metal frame.',
    ]);
});

test('a request separates a metal door assembly specification', function () {
    $found = collect(LeadRequestScan::findings(<<<'TXT'
8 complete metal door assemblies: 7 at 2'-8" x 7'-0" and 1 at 3'-0" x 7'-0"
Not fire rated; welded frames with drywall return; seamless door edges
Vision lite approx. 15" x 20" - window/porthole options requested
(shape to be confirmed - rectangular or porthole)

Perimeter sound seals, automatic door bottom, and threshold
Cam-lift hinges, surface-mounted closers, passage-function locksets
STC 38-40 for the complete assembly, vision lite included, tested
per ASTM E90 / E413
TXT))->pluck('term');

    expect($found->all())->toBe([
        '8 complete metal door assemblies: 7 at 2\'-8" x 7\'-0" and 1 at 3\'-0" x 7\'-0"',
        'Not fire rated; welded frames with drywall return; seamless door edges',
        "Vision lite approx. 15\" x 20\" - window/porthole options requested\n(shape to be confirmed - rectangular or porthole)",
        'Perimeter sound seals, automatic door bottom, and threshold',
        'Cam-lift hinges, surface-mounted closers, passage-function locksets',
        "STC 38-40 for the complete assembly, vision lite included, tested\nper ASTM E90 / E413",
    ]);
});

test('a request that only says doors keeps the door keyword', function () {
    $found = collect(LeadRequestScan::findings('Please price the doors.'))->pluck('term');

    expect($found->all())->toBe(['Please price the doors.']);
});
