<?php

use App\Support\AppDeployStatus;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    @unlink(AppDeployStatus::flagPath());
    @unlink(AppDeployStatus::versionPath());
    @unlink(storage_path('framework/down'));
    @unlink(base_path('.git/index.lock'));
});

test('app deploy status uses the live release fingerprint and stays idle without a flag', function () {
    $version = AppDeployStatus::version();

    expect(AppDeployStatus::updating())->toBeFalse()
        ->and($version)->not->toBe('')
        ->and($version)->not->toBe('dev')
        ->and(AppDeployStatus::payload())->toBe([
            'updating' => false,
            'version' => $version,
        ]);
});

test('app deploy status reports updating when the deploy flag, down file, or git lock exists', function () {
    file_put_contents(AppDeployStatus::flagPath(), '1');

    expect(AppDeployStatus::updating())->toBeTrue();

    unlink(AppDeployStatus::flagPath());
    file_put_contents(storage_path('framework/down'), json_encode(['except' => []]));

    expect(AppDeployStatus::updating())->toBeTrue();

    unlink(storage_path('framework/down'));
    file_put_contents(base_path('.git/index.lock'), '1');

    expect(AppDeployStatus::updating())->toBeTrue();
});
