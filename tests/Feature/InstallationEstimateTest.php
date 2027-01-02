<?php

use App\Models\Contractor;
use App\Models\Employee;
use App\Models\EmployeePayRate;
use App\Models\InstallationEstimateLine;
use App\Models\InstallationEstimatePackage;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Quotation;
use App\Models\Skill;
use App\Models\Takeoff;
use App\Models\TakeoffOpening;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\InstallationEstimateCalculator;
use Inertia\Testing\AssertableInertia as Assert;

function estimateUser(string $level = UserLevel::ADMIN): User
{
    $record = UserLevel::firstOrCreate(['name' => $level]);

    return User::factory()->create(['level_id' => $record->id]);
}

function estimateProject(User $user): Project
{
    return Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
        'project_status_id' => ProjectStatus::query()->value('id'),
    ]);
}

function estimateProjectPayload(Project $project, array $packages): array
{
    return [
        'name' => $project->name,
        'project_number' => $project->project_number ?? '',
        'assigned_to' => '',
        'status_id' => $project->project_status_id ?: ProjectStatus::query()->value('id'),
        'priority' => $project->priority ?: 'normal',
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
        'installation_estimate_packages' => $packages,
    ];
}

test('guests and users without project access cannot open installation estimates', function () {
    $admin = estimateUser();
    $project = estimateProject($admin);

    $this->get(route('admin.projects.installation-estimates.index', $project))
        ->assertRedirect(route('login'));

    $regular = User::factory()->create();

    $this->actingAs($regular)
        ->get(route('admin.projects.installation-estimates.index', $project))
        ->assertForbidden();
});

test('an nda project keeps installation estimates closed until the user is allowed', function () {
    $admin = estimateUser(UserLevel::SUPER_ADMIN);
    $user = estimateUser();
    $project = Project::create([
        'name' => 'Sealed hangar',
        'priority' => 'normal',
        'created_by' => $admin->id,
        'is_nda' => true,
    ]);

    $this->actingAs($user)
        ->get(route('admin.projects.installation-estimates.index', $project))
        ->assertForbidden();
});

test('the installation estimate editor lives on the project add and update form', function () {
    $user = estimateUser();
    $project = estimateProject($user);

    $this->actingAs($user)
        ->get(route('admin.projects.installation-estimates.index', $project))
        ->assertRedirect(route('admin.projects.edit', [
            'project' => $project,
            'section' => 'installation-estimates',
        ]));

    $this->actingAs($user)
        ->get(route('admin.projects.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Create')
            ->has('options.laborSkills'));

    $employee = Employee::create([
        'first_name' => 'Riley',
        'last_name' => 'Painter',
        'email' => 'riley.estimate@example.com',
        'employment_status' => Employee::STATUS_ACTIVE,
    ]);
    $skill = Skill::query()->create(['name' => 'Painter']);
    $employee->payRates()->create([
        'skill_id' => $skill->id,
        'rate_type' => EmployeePayRate::RATE_HOURLY,
        'amount' => 40,
    ]);
    $employee->payRates()->create([
        'skill_id' => $skill->id,
        'rate_type' => EmployeePayRate::RATE_DAILY,
        'amount' => 320,
    ]);

    $this->actingAs($user)
        ->get(route('admin.projects.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Create')
            ->where('options.laborSkills', function ($skills) {
                $painter = collect($skills)->firstWhere('name', 'Painter');

                return $painter
                    && collect($painter['rates'])->pluck('rate_type')->sort()->values()->all() === ['daily', 'hourly']
                    && collect($painter['rates'])->firstWhere('rate_type', 'daily')['amount'] === '320.00';
            }));

    $this->actingAs($user)
        ->get(route('admin.projects.edit', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Edit')
            ->where('project.installation_estimate_packages', []));

    $this->actingAs($user)
        ->get(route('admin.projects.edit', ['project' => $project, 'section' => 'installation-estimates']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Projects/Edit'));

    $this->actingAs($user)
        ->get(route('admin.projects.show', ['project' => $project, 'section' => 'installation-estimates']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Projects/Show'));
});

test('project edit brings takeoff openings into the installation estimate payload', function () {
    $user = estimateUser();
    $project = estimateProject($user);
    $takeoff = Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
    TakeoffOpening::create([
        'takeoff_id' => $takeoff->id,
        'tag' => 'D-101',
        'opening_type' => 'door',
        'quantity' => 2,
        'hardware_set' => 'HW-1',
        'location' => 'Lobby',
        'disposition' => 'active',
    ]);
    TakeoffOpening::create([
        'takeoff_id' => $takeoff->id,
        'tag' => 'D-999',
        'opening_type' => 'door',
        'quantity' => 1,
        'disposition' => 'excluded',
    ]);

    $this->actingAs($user)
        ->get(route('admin.projects.edit', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Edit')
            ->has('project.takeoff_openings', 1)
            ->where('project.takeoff_openings.0.tag', 'D-101')
            ->where('project.takeoff_openings.0.quantity', '2.00')
            ->where('project.takeoff_openings.0.hardware_set', 'HW-1'));
});

test('a project can save estimate packages and line items from add and update', function () {
    $user = estimateUser();
    $project = estimateProject($user);

    $this->actingAs($user)
        ->patch(route('admin.projects.update', $project), estimateProjectPayload($project, [
            [
                'uuid' => null,
                'name' => 'Overhead Doors',
                'status' => 'review',
                'notes' => 'Bay doors',
                'contingency_enabled' => true,
                'contingency_percent' => 10,
                'overhead_enabled' => true,
                'overhead_percent' => 5,
                'lines' => [
                    [
                        'uuid' => null,
                        'section' => 'labor',
                        'payload' => [
                            'role' => 'Installer',
                            'qty' => 2,
                            'hours' => 8,
                            'hourly_rate' => 50,
                            'burden_percent' => 10,
                        ],
                    ],
                    [
                        'uuid' => null,
                        'section' => 'equipment',
                        'payload' => [
                            'item' => 'Scissor lift',
                            'qty' => 1,
                            'duration' => 2,
                            'duration_unit' => 'days',
                            'rate' => 150,
                            'delivery_fee' => 40,
                        ],
                    ],
                    [
                        'uuid' => null,
                        'section' => 'opening_prep',
                        'payload' => [
                            'opening_tag' => 'D-101',
                            'prep_task' => 'Frame modification',
                            'qty' => 1,
                            'unit_cost' => 0,
                            'labor_hours' => 2,
                            'labor_rate' => 60,
                            'material_cost' => 25,
                        ],
                    ],
                    [
                        'uuid' => null,
                        'section' => 'hardware',
                        'payload' => [
                            'opening_tag' => 'D-101',
                            'hardware_set' => 'HW-1',
                            'description' => 'Closer',
                            'qty' => 2,
                            'time_per_unit' => 30,
                            'time_unit' => 'minutes',
                            'labor_rate' => 50,
                        ],
                    ],
                ],
            ],
        ]))
        ->assertRedirect();

    $package = InstallationEstimatePackage::query()->first();

    expect($package)->not->toBeNull()
        ->and($package->name)->toBe('Overhead Doors')
        ->and($package->status)->toBe('review')
        ->and($package->lines)->toHaveCount(4);

    $package->load('lines');
    $totals = InstallationEstimateCalculator::packageTotals($package);

    expect($totals['labor'])->toBe(880.0)
        ->and($totals['equipment'])->toBe(340.0)
        ->and($totals['opening_prep'])->toBe(145.0)
        ->and($totals['hardware'])->toBe(50.0)
        ->and($totals['contingency'])->toBe(141.5)
        ->and($totals['overhead'])->toBe(77.83)
        ->and($totals['grand'])->toBe(1634.33);

    $this->actingAs($user)
        ->get(route('admin.projects.edit', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Edit')
            ->where('project.installation_estimates.count', 1)
            ->where('project.installation_estimates.total', 1634.33)
            ->where('project.installation_estimate_packages.0.name', 'Overhead Doors')
            ->where('project.installation_estimate_packages.0.status', 'review'));

    $this->actingAs($user)
        ->get(route('admin.projects.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.installation_estimates.count', 1)
            ->where('project.installation_estimates.total', 1634.33));
});

test('packages can be duplicated and deleted from the project form payload', function () {
    $user = estimateUser();
    $project = estimateProject($user);
    $package = InstallationEstimatePackage::create([
        'project_id' => $project->id,
        'name' => 'Package A',
        'status' => 'draft',
        'created_by' => $user->id,
    ]);
    InstallationEstimateLine::create([
        'installation_estimate_package_id' => $package->id,
        'section' => 'labor',
        'sort_order' => 1,
        'payload' => [
            'role' => 'Installer',
            'qty' => 1,
            'hours' => 4,
            'hourly_rate' => 40,
            'burden_percent' => 0,
        ],
        'subtotal' => 160,
    ]);

    $this->actingAs($user)
        ->patch(route('admin.projects.update', $project), estimateProjectPayload($project, [
            [
                'uuid' => $package->uuid,
                'name' => 'Package A',
                'status' => 'draft',
                'notes' => '',
                'contingency_enabled' => false,
                'contingency_percent' => 0,
                'overhead_enabled' => false,
                'overhead_percent' => 0,
                'lines' => [
                    [
                        'uuid' => $package->lines()->first()->uuid,
                        'section' => 'labor',
                        'payload' => [
                            'role' => 'Installer',
                            'qty' => 1,
                            'hours' => 4,
                            'hourly_rate' => 40,
                            'burden_percent' => 0,
                        ],
                    ],
                ],
            ],
            [
                'uuid' => null,
                'name' => 'Package A copy',
                'status' => 'draft',
                'notes' => '',
                'contingency_enabled' => false,
                'contingency_percent' => 0,
                'overhead_enabled' => false,
                'overhead_percent' => 0,
                'lines' => [
                    [
                        'uuid' => null,
                        'section' => 'labor',
                        'payload' => [
                            'role' => 'Installer',
                            'qty' => 1,
                            'hours' => 4,
                            'hourly_rate' => 40,
                            'burden_percent' => 0,
                        ],
                    ],
                ],
            ],
        ]))
        ->assertRedirect();

    expect(InstallationEstimatePackage::query()->count())->toBe(2)
        ->and(InstallationEstimateLine::query()->count())->toBe(2);

    $this->actingAs($user)
        ->patch(route('admin.projects.update', $project), estimateProjectPayload($project, [
            [
                'uuid' => $package->uuid,
                'name' => 'Package A',
                'status' => 'draft',
                'notes' => '',
                'contingency_enabled' => false,
                'contingency_percent' => 0,
                'overhead_enabled' => false,
                'overhead_percent' => 0,
                'lines' => [
                    [
                        'uuid' => $package->lines()->first()->uuid,
                        'section' => 'labor',
                        'payload' => [
                            'role' => 'Installer',
                            'qty' => 1,
                            'hours' => 4,
                            'hourly_rate' => 40,
                            'burden_percent' => 0,
                        ],
                    ],
                ],
            ],
        ]))
        ->assertRedirect();

    expect(InstallationEstimatePackage::query()->count())->toBe(1);
});

test('estimate packages and lines keep the project and package relations', function () {
    $user = estimateUser();
    $project = estimateProject($user);
    $package = InstallationEstimatePackage::create([
        'project_id' => $project->id,
        'name' => 'Keystone package',
        'status' => 'draft',
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);
    $labor = InstallationEstimateLine::create([
        'installation_estimate_package_id' => $package->id,
        'section' => 'labor',
        'sort_order' => 1,
        'payload' => [
            'role' => 'Installer',
            'qty' => 1,
            'hours' => 2,
            'hourly_rate' => 40,
            'burden_percent' => 0,
        ],
        'subtotal' => 80,
    ]);
    InstallationEstimateLine::create([
        'installation_estimate_package_id' => $package->id,
        'section' => 'hardware',
        'sort_order' => 2,
        'payload' => [
            'description' => 'Closer',
            'qty' => 1,
            'time_per_unit' => 30,
            'time_unit' => 'minutes',
            'labor_rate' => 40,
        ],
        'subtotal' => 20,
    ]);

    $project->load(['installationEstimatePackages.lines', 'installationEstimateLines']);
    $package->load(['project', 'creator', 'updater', 'laborLines', 'hardwareLines']);
    $labor->load('package.project');

    expect($project->installationEstimatePackages)->toHaveCount(1)
        ->and($project->installationEstimateLines)->toHaveCount(2)
        ->and($package->project->is($project))->toBeTrue()
        ->and($package->creator->is($user))->toBeTrue()
        ->and($package->updater->is($user))->toBeTrue()
        ->and($package->laborLines)->toHaveCount(1)
        ->and($package->hardwareLines)->toHaveCount(1)
        ->and($labor->package->project->is($project))->toBeTrue();
});

test('estimate totals can be exported and pushed into a quotation draft', function () {
    $user = estimateUser();
    $project = estimateProject($user);
    $contractor = Contractor::create(['name' => 'Turner Construction']);
    $project->contractors()->attach($contractor->id);

    $package = InstallationEstimatePackage::create([
        'project_id' => $project->id,
        'name' => 'Detention Hardware',
        'status' => 'final',
        'created_by' => $user->id,
    ]);
    InstallationEstimateLine::create([
        'installation_estimate_package_id' => $package->id,
        'section' => 'hardware',
        'sort_order' => 1,
        'payload' => [
            'opening_tag' => 'D-12',
            'hardware_set' => 'DH-1',
            'description' => 'Lockset',
            'qty' => 1,
            'time_per_unit' => 1,
            'time_unit' => 'hours',
            'labor_rate' => 75,
        ],
        'subtotal' => 75,
    ]);

    $csv = $this->actingAs($user)
        ->get(route('admin.projects.installation-estimates.package.export.csv', [$project, $package]))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=utf-8');

    expect($csv->streamedContent())
        ->toContain('Rate type')
        ->toContain('Lockset')
        ->toContain('75.00');

    $this->actingAs($user)
        ->get(route('admin.projects.installation-estimates.package.export.pdf', [$project, $package]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($user)
        ->get(route('admin.projects.installation-estimates.print', $project))
        ->assertOk()
        ->assertSee('Print estimate', false)
        ->assertSee('Installation estimate', false)
        ->assertSee('Lockset', false);

    $this->actingAs($user)
        ->post(route('admin.projects.installation-estimates.push-quotation', $project))
        ->assertRedirect();

    $quotation = Quotation::query()->first();

    expect($quotation)->not->toBeNull()
        ->and($quotation->status)->toBe('draft')
        ->and((float) $quotation->project_amount)->toBe(75.0)
        ->and($quotation->lineItems()->where('description', 'Installation estimate: Detention Hardware')->exists())->toBeTrue();
});

test('masked labor amounts save as plain numbers', function () {
    $user = estimateUser();
    $project = estimateProject($user);

    $this->actingAs($user)
        ->patch(route('admin.projects.update', $project), estimateProjectPayload($project, [
            [
                'uuid' => null,
                'name' => 'Masked labor',
                'status' => 'draft',
                'notes' => null,
                'contingency_enabled' => false,
                'contingency_percent' => '0',
                'overhead_enabled' => false,
                'overhead_percent' => '0',
                'lines' => [
                    [
                        'uuid' => null,
                        'section' => 'labor',
                        'payload' => [
                            'role' => 'Installer',
                            'qty' => '1,000',
                            'hours' => '2',
                            'hourly_rate' => '$50.00',
                            'burden_percent' => '0',
                        ],
                    ],
                ],
            ],
        ]))
        ->assertRedirect();

    $line = InstallationEstimateLine::query()->first();

    expect($line)->not->toBeNull()
        ->and((float) $line->payload['qty'])->toBe(1000.0)
        ->and((float) $line->payload['hourly_rate'])->toBe(50.0)
        ->and((float) $line->subtotal)->toBe(100000.0);
});

test('labor can save the selected skill rate type', function () {
    $user = estimateUser();
    $project = estimateProject($user);

    $this->actingAs($user)
        ->patch(route('admin.projects.update', $project), estimateProjectPayload($project, [
            [
                'uuid' => null,
                'name' => 'Daily labor',
                'status' => 'draft',
                'notes' => null,
                'contingency_enabled' => false,
                'contingency_percent' => '0',
                'overhead_enabled' => false,
                'overhead_percent' => '0',
                'lines' => [
                    [
                        'uuid' => null,
                        'section' => 'labor',
                        'payload' => [
                            'role' => 'Painter',
                            'rate_type' => 'daily',
                            'qty' => 2,
                            'hours' => 3,
                            'hourly_rate' => 320,
                            'burden_percent' => 0,
                        ],
                    ],
                ],
            ],
        ]))
        ->assertRedirect();

    $line = InstallationEstimateLine::query()->first();

    expect($line)->not->toBeNull()
        ->and($line->payload['rate_type'])->toBe('daily')
        ->and((float) $line->subtotal)->toBe(1920.0);
});
