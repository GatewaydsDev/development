<?php

use App\Models\Project;
use App\Models\Quotation;
use App\Models\SecurityManual;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use Inertia\Testing\AssertableInertia as Assert;

function securityUser(string $level): User
{
    return User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => $level])->id,
    ]);
}

test('staff can read a published manual and acknowledge it without the manual text being stored in the audit log', function () {
    $employee = securityUser(UserLevel::EMPLOYEE);
    $manual = SecurityManual::query()->where('title', 'All-employee security manual')->firstOrFail();
    $phrase = 'Do not share passwords';

    $this->actingAs($employee)
        ->get(route('admin.security-manuals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/SecurityManual/Index')
            ->where('manuals', fn ($manuals) => collect($manuals)->contains(fn ($row) => $row['title'] === 'All-employee security manual')
                && collect($manuals)->doesntContain(fn ($row) => $row['title'] === 'Estimating payment-change rule')));

    $this->actingAs($employee)
        ->post(route('admin.security-manuals.acknowledge', $manual))
        ->assertRedirect();

    $stored = json_encode(UserActivity::query()->where('user_id', $employee->id)->where('action', 'acknowledged security manual')->first()?->getAttributes());

    expect($stored)->not->toContain($phrase);
});

test('a draft manual stays hidden and a visitor cannot open the manual', function () {
    $employee = securityUser(UserLevel::EMPLOYEE);
    $draft = SecurityManual::query()->create([
        'title' => 'Unpublished shop note',
        'version' => '9.9',
        'content' => 'Not ready.',
        'role_scope' => 'all',
        'is_published' => false,
    ]);

    $this->actingAs($employee)
        ->get(route('admin.security-manuals.show', $draft))
        ->assertForbidden();

    $this->actingAs(securityUser(UserLevel::VISITOR))
        ->get(route('admin.security-manuals.index'))
        ->assertForbidden();
});

test('a manager can publish a manual version', function () {
    $admin = securityUser(UserLevel::ADMINISTRATOR);

    $this->actingAs($admin)
        ->post(route('admin.security-manuals.store'), [
            'title' => 'Project desk rule',
            'version' => '1.2',
            'summary' => 'Project managers confirm payment changes by phone.',
            'content' => 'Call a known number before a payment change.',
            'role_scope' => 'project_management',
            'is_published' => true,
        ])
        ->assertRedirect();

    $manual = SecurityManual::query()->where('title', 'Project desk rule')->first();

    expect($manual?->is_published)->toBeTrue()
        ->and(UserActivity::query()->where('action', 'published security manual')->where('user_id', $admin->id)->exists())->toBeTrue();
});

test('a proposal draft uses the project and keeps the note out of the audit log', function () {
    $admin = securityUser(UserLevel::SUPER_ADMIN);
    $project = Project::query()->create([
        'name' => 'Harbor lab',
        'project_number' => 'P-SEC-1',
        'priority' => 'normal',
        'created_by' => $admin->id,
    ]);
    $quotation = Quotation::query()->create([
        'project_id' => $project->id,
        'title' => 'Harbor proposal',
        'project_amount' => '1250.00',
        'notes' => 'violet hinge private note',
        'created_by' => $admin->id,
    ]);

    $response = $this->actingAs($admin)->postJson(route('admin.proposal-emails.store'), [
        'template' => 'project_proposal',
        'record_type' => 'quotation',
        'record_id' => $quotation->uuid,
    ]);

    $response->assertOk();
    expect($response->json('subject'))->toContain('Proposal: Harbor lab')
        ->and($response->json('body'))->toContain('violet hinge private note')
        ->and($response->json('body'))->toContain('1,250.00');

    $stored = json_encode(UserActivity::query()->where('action', 'generated proposal email')->first()?->getAttributes());

    expect($stored)->not->toContain('violet hinge private note');
});

test('an nda project does not release a proposal draft to someone outside the list', function () {
    $admin = securityUser(UserLevel::ADMINISTRATOR);
    $project = Project::query()->create([
        'name' => 'Restricted lab',
        'project_number' => 'P-SEC-2',
        'priority' => 'normal',
        'is_nda' => true,
        'created_by' => $admin->id,
    ]);
    $quotation = Quotation::query()->create([
        'project_id' => $project->id,
        'title' => 'Restricted proposal',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->postJson(route('admin.proposal-emails.store'), [
        'template' => 'project_proposal',
        'record_type' => 'quotation',
        'record_id' => $quotation->uuid,
    ])->assertForbidden();
});
