<?php

use App\Support\AppDeployStatus;

afterEach(function () {
    @unlink(AppDeployStatus::flagPath());
    @unlink(AppDeployStatus::versionPath());
    @unlink(base_path('.git/index.lock'));

    if (app()->isDownForMaintenance()) {
        $this->artisan('up');
    }
});

test('guests can read the app version without a database-backed session', function () {
    $version = AppDeployStatus::version();

    $response = $this->getJson('/api/app-version')
        ->assertOk()
        ->assertExactJson([
            'updating' => false,
            'version' => $version,
        ]);

    expect($version)->not->toBe('dev')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the app version endpoint reports updating while a deploy flag is present', function () {
    file_put_contents(AppDeployStatus::flagPath(), '1');

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJson([
            'updating' => true,
            'version' => AppDeployStatus::version(),
        ]);
});

test('the app version endpoint stays available during maintenance mode', function () {
    $this->artisan('down')->assertSuccessful();

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJson([
            'updating' => true,
            'version' => AppDeployStatus::version(),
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
