<?php

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Models\UserLevel;
use Inertia\Testing\AssertableInertia as Assert;

test('the project list can change how many projects show on each page', function () {
    $admin = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
    ]);
    $statusId = ProjectStatus::idFor('lead');

    foreach (range(1, 6) as $number) {
        Project::create([
            'name' => 'Paged Project '.$number,
            'project_status_id' => $statusId,
            'priority' => 'normal',
            'created_by' => $admin->id,
        ]);
    }

    $this->actingAs($admin)
        ->get(route('admin.projects.index', ['per_page' => 5]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Index')
            ->where('projects.per_page', 5)
            ->where('filters.per_page', 5)
            ->has('projects.data', 5)
            ->where('projects.total', 6)
        );

    $this->actingAs($admin)
        ->get(route('admin.projects.index', ['per_page' => 7]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('projects.per_page', 10)
            ->where('filters.per_page', 10)
        );
});

test('the project list can be exported as csv', function () {
    $admin = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
    ]);
    Project::create([
        'name' => 'CSV Harbor Doors',
        'project_number' => 'P-CSV-1',
        'project_status_id' => ProjectStatus::idFor('lead'),
        'priority' => 'normal',
        'created_by' => $admin->id,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.projects.export.csv', ['search' => 'CSV Harbor']))
        ->assertOk();

    $csv = $response->streamedContent();

    expect((string) $response->headers->get('content-type'))->toContain('text/csv')
        ->and((string) $response->headers->get('content-disposition'))->toContain('project-directory-'.now()->year.'.csv')
        ->and($csv)->toContain('CSV Harbor Doors')
        ->and($csv)->toContain('P-CSV-1')
        ->and($csv)->toContain('Project number');
});
