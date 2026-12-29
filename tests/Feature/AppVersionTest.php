<?php

use App\Support\AppDeployStatus;

afterEach(function () {
    @unlink(AppDeployStatus::flagPath());
    @unlink(AppDeployStatus::versionPath());

    if (app()->isDownForMaintenance()) {
        $this->artisan('up');
    }
});

test('guests can read the app version without a database-backed session', function () {
    file_put_contents(AppDeployStatus::versionPath(), json_encode(['version' => 'feedbee']));

    $response = $this->getJson('/api/app-version')
        ->assertOk()
        ->assertExactJson([
            'updating' => false,
            'version' => 'feedbee',
        ]);

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the app version endpoint reports updating while a deploy flag is present', function () {
    file_put_contents(AppDeployStatus::flagPath(), '1');
    file_put_contents(AppDeployStatus::versionPath(), json_encode(['version' => 'feedbee']));

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJson([
            'updating' => true,
            'version' => 'feedbee',
        ]);
});

test('the app version endpoint stays available during maintenance mode', function () {
    file_put_contents(AppDeployStatus::versionPath(), json_encode(['version' => 'feedbee']));

    $this->artisan('down')->assertSuccessful();

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJson([
            'updating' => true,
            'version' => 'feedbee',
        ]);

    $this->get('/login')->assertStatus(503);
});

test('the deploy status command writes and clears the updating flag', function () {
    $this->artisan('app:deploy-status', ['state' => 'start'])->assertSuccessful();

    expect(is_file(AppDeployStatus::flagPath()))->toBeTrue()
        ->and(AppDeployStatus::updating())->toBeTrue();

    $this->artisan('app:deploy-status', ['state' => 'done'])->assertSuccessful();

    expect(is_file(AppDeployStatus::flagPath()))->toBeFalse()
        ->and(is_file(AppDeployStatus::versionPath()))->toBeTrue()
        ->and(AppDeployStatus::version())->not->toBe('');
});
