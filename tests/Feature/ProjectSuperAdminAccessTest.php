<?php

use App\Models\User;
use App\Models\UserLevel;
use App\Support\ProjectAccess;
use Inertia\Testing\AssertableInertia as Assert;

test('a super administrator keeps project create access when the user level is Foreman', function () {
    $foremanLevel = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    $master = User::factory()->create([
        'level_id' => $foremanLevel->id,
        'role' => 'foreman',
    ]);
    $master->forceFill(['is_master' => true])->save();
    $master = $master->fresh();

    expect($master->isSuperAdmin())->toBeTrue()
        ->and(ProjectAccess::canCreate($master))->toBeTrue()
        ->and(ProjectAccess::canUpdate($master))->toBeTrue()
        ->and(ProjectAccess::canDelete($master))->toBeTrue();

    $this->actingAs($master)
        ->get(route('admin.projects.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Index')
            ->where('options.can.create', true)
            ->where('options.can.update', true)
        );

    $this->actingAs($master)
        ->get(route('admin.projects.create'))
        ->assertOk();
});

test('a Super Administrator level can create projects', function () {
    $level = UserLevel::firstOrCreate(['name' => 'Super Administrator']);
    $admin = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_administrator',
    ]);

    expect($admin->isSuperAdmin())->toBeTrue()
        ->and(ProjectAccess::canCreate($admin))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.projects.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('options.can.create', true)
        );
});

test('a Foreman without super administrator access cannot create projects', function () {
    $foremanLevel = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    $foreman = User::factory()->create([
        'level_id' => $foremanLevel->id,
        'role' => 'foreman',
    ]);

    expect($foreman->isSuperAdmin())->toBeFalse()
        ->and(ProjectAccess::canCreate($foreman))->toBeFalse();

    $this->actingAs($foreman)
        ->get(route('admin.projects.create'))
        ->assertForbidden();
});
