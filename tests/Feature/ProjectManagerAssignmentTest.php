<?php

use App\Models\EmployeeWorkSchedule;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Models\UserLevel;
use Inertia\Testing\AssertableInertia as Assert;

function projectManagerAdmin(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create(['level_id' => $level->id]);
}

test('a project has one project manager that the project and job crew lists can filter', function () {
    $admin = projectManagerAdmin();
    $level = UserLevel::firstOrCreate(['name' => UserLevel::PROJECT_MANAGER]);
    $ana = User::factory()->create([
        'name' => 'Ana Project',
        'level_id' => $level->id,
    ]);
    $luis = User::factory()->create([
        'name' => 'Luis Project',
        'level_id' => $level->id,
    ]);
    $other = User::factory()->create(['name' => 'Office Admin']);
    $statusId = ProjectStatus::idFor('lead');

    $this->actingAs($admin)
        ->post(route('admin.projects.store'), [
            'name' => 'North Hangar',
            'project_number' => 'P-PM-1',
            'assigned_to' => '',
            'project_manager_id' => $ana->id,
            'status_id' => $statusId,
            'priority' => 'normal',
            'site_address_line_1' => '',
            'site_address_line_2' => '',
            'site_city' => '',
            'site_state' => '',
            'site_postal_code' => '',
            'site_country' => '',
            'estimated_start_date' => '',
            'estimated_end_date' => '',
            'completed_at' => '',
            'public_notes' => '',
            'internal_notes' => '',
            'budget_amount' => '',
            'contractors' => [],
            'scopes' => [],
            'revisions' => [],
        ])
        ->assertSessionHasNoErrors();

    $project = Project::query()->where('name', 'North Hangar')->firstOrFail();
    expect($project->project_manager_id)->toBe($ana->id);

    $this->actingAs($admin)
        ->post(route('admin.projects.store'), [
            'name' => 'South Hangar',
            'project_number' => 'P-PM-2',
            'assigned_to' => '',
            'project_manager_id' => $other->id,
            'status_id' => $statusId,
            'priority' => 'normal',
            'contractors' => [],
            'scopes' => [],
            'revisions' => [],
        ])
        ->assertSessionHasErrors('project_manager_id');

    $this->actingAs($admin)
        ->get(route('admin.projects.index', ['project_manager' => $ana->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Index')
            ->has('projects.data', 1)
            ->where('projects.data.0.name', 'North Hangar')
            ->where('projects.data.0.project_manager.name', 'Ana Project')
            ->where('options.projectManagers', fn ($managers) => collect($managers)->pluck('name')->sort()->values()->all() === ['Ana Project', 'Luis Project'])
        );

    $this->actingAs($admin)
        ->get(route('admin.projects.index', ['search' => 'Ana Project']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('projects.data', 1)
            ->where('projects.data.0.name', 'North Hangar')
        );

    $this->actingAs($admin)
        ->patch(route('admin.projects.project-manager', $project), [
            'project_manager_id' => $luis->id,
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Project manager updated.');

    expect($project->fresh()->project_manager_id)->toBe($luis->id);

    $this->actingAs($admin)
        ->patch(route('admin.projects.project-manager', $project), [
            'project_manager_id' => null,
        ])
        ->assertSessionHasNoErrors();

    expect($project->fresh()->project_manager_id)->toBeNull();

    $project->update(['project_manager_id' => $luis->id]);

    EmployeeWorkSchedule::create([
        'project_id' => $project->id,
        'starts_on' => '2026-12-09',
        'ends_on' => '2026-12-09',
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
        'foreman_user_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.employee-schedules.index', [
            'date' => '2026-12-09',
            'project_manager' => $luis->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/EmployeeSchedules/Index')
            ->has('schedules.data', 1)
            ->where('schedules.data.0.project.project_manager.name', 'Luis Project')
            ->where('filters.project_manager', (string) $luis->id)
        );

    $this->actingAs($admin)
        ->get(route('admin.employee-schedules.index', [
            'date' => '2026-12-09',
            'search' => 'Luis Project',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('schedules.data', 1));

    $this->actingAs($admin)
        ->get(route('admin.employee-schedules.index', [
            'date' => '2026-12-09',
            'search' => 'Ana Project',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('schedules.data', 0));
});
