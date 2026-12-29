<?php

use App\Support\AppDeployStatus;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    @unlink(AppDeployStatus::flagPath());
    @unlink(AppDeployStatus::versionPath());
    @unlink(storage_path('framework/down'));
});

test('app deploy status reads the version file and stays idle without a flag', function () {
    file_put_contents(AppDeployStatus::versionPath(), json_encode(['version' => 'abc1234']));

    expect(AppDeployStatus::updating())->toBeFalse()
        ->and(AppDeployStatus::version())->toBe('abc1234')
        ->and(AppDeployStatus::payload())->toBe([
            'updating' => false,
            'version' => 'abc1234',
        ]);
});

test('app deploy status reports updating when the deploy flag or down file exists', function () {
    file_put_contents(AppDeployStatus::flagPath(), '1');

    expect(AppDeployStatus::updating())->toBeTrue();

    unlink(AppDeployStatus::flagPath());
    file_put_contents(storage_path('framework/down'), json_encode(['except' => []]));

    expect(AppDeployStatus::updating())->toBeTrue();
});
