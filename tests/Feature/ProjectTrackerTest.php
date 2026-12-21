<?php

use App\Models\Company;
use App\Models\PricingClass;
use App\Models\Project;
use App\Models\ProjectControl;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Models\UserLevel;
use Inertia\Testing\AssertableInertia as Assert;

function trackerAdmin(): User
{
    return User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
    ]);
}

test('the edit project page includes tracker fields and pricing classes', function () {
    $admin = trackerAdmin();
    $project = Project::create([
        'name' => 'Tracker Edit Project',
        'created_by' => $admin->id,
        'priority' => 'normal',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.projects.edit', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Projects/Edit')
            ->where('project.award_status', 'pending')
            ->where('project.include_in_pipeline', true)
            ->has('project.flags')
            ->has('options.pricingClasses', 4)
            ->where('options.pricingClasses.0.name', fn ($name) => is_string($name) && $name !== '')
        );
});

test('a project update saves normalized tracker rows and computed totals', function () {
    $admin = trackerAdmin();
    $vendor = Company::create(['name' => 'Hardware Supply Co', 'is_active' => true]);
    $pricingClass = PricingClass::query()->where('slug', 'supply_installation')->firstOrFail();
    $project = Project::create([
        'name' => 'Tracker Save Project',
        'created_by' => $admin->id,
        'priority' => 'normal',
    ]);
    $project->prices()->create([
        'label' => 'Base',
        'amount' => 10000,
        'sort_order' => 1,
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.projects.update', $project), [
            'name' => 'Tracker Save Project',
            'status_id' => $project->project_status_id,
            'priority' => 'normal',
            'job_code' => 'J-002',
            'award_status' => 'pending',
            'probability' => 40,
            'include_in_pipeline' => true,
            'pricing_class_id' => $pricingClass->id,
            'assembly_count' => 12,
            'scope_summary' => 'Supply and install rated openings.',
            'bid_quote_date' => '2026-12-01',
            'next_follow_up_date' => now()->subDay()->toDateString(),
            'next_step' => 'Call the estimator.',
            'bonding_required' => 'yes',
            'customer_deposit_pct' => 25,
            'payment_billing_plan' => 'Deposit then progress draws.',
            'lead_time_weeks_min' => 8,
            'lead_time_weeks_max' => 12,
            'lead_time_notes' => 'After approved submittals.',
            'prices' => [
                ['label' => 'Base', 'amount' => 10000],
            ],
            'cost_items' => [
                [
                    'cost_category' => 'material',
                    'description' => 'Doors and frames',
                    'amount' => 4000,
                    'vendor_company_id' => $vendor->id,
                    'is_active' => true,
                ],
                [
                    'cost_category' => 'freight_handling',
                    'description' => 'Freight',
                    'amount' => 500,
                    'is_active' => true,
                ],
            ],
            'payment_milestones' => [
                [
                    'direction' => 'receivable',
                    'label' => 'Deposit',
                    'percentage' => 25,
                    'amount' => 2500,
                    'expected_date' => '2026-12-15',
                ],
            ],
            'references' => [
                [
                    'reference_type' => 'quote_pdf',
                    'label' => 'Vendor quote',
                    'url_or_path' => 'https://example.test/quote.pdf',
                ],
            ],
            'status_updates' => [
                [
                    'update_type' => 'follow_up',
                    'body' => 'Left a voicemail.',
                ],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.projects.index', ['highlight' => $project->uuid]));

    $project->refresh()->load(['costItems', 'paymentMilestones', 'references', 'statusUpdates', 'prices']);

    expect($project->job_code)->toBe('J-002')
        ->and($project->pricing_class_id)->toBe($pricingClass->id)
        ->and($project->costItems)->toHaveCount(2)
        ->and($project->paymentMilestones)->toHaveCount(1)
        ->and($project->references)->toHaveCount(1)
        ->and($project->statusUpdates)->toHaveCount(1)
        ->and($project->est_total_direct_cost)->toBe('4500.00')
        ->and($project->est_gross_profit)->toBe('5500.00')
        ->and($project->est_gross_margin_pct)->toBe('55.00')
        ->and($project->deposit_required_amount)->toBe('2500.00')
        ->and($project->flags)->toContain('FOLLOW-UP OVERDUE')
        ->and($project->flags)->not->toContain('DIRECT COST INCOMPLETE')
        ->and($project->flags)->not->toContain('DEPOSIT TERMS NEEDED');
});

test('converting a job copies tracker costs milestones and references onto the project', function () {
    $admin = trackerAdmin();
    ProjectStatus::query()->firstOrCreate(['name' => 'Lead']);
    $job = ProjectControl::create([
        'job_code' => 'J-880',
        'name' => 'Copied Tracker Job',
        'pipeline_status' => 'active',
        'award_status' => 'Pending',
        'probability' => '60%',
        'pricing_class' => 'Supply Only',
        'assembly_count' => 4,
        'scope_summary' => 'Supply only package.',
        'material_cost' => 1200,
        'freight_cost' => 80,
        'labor_cost' => 300,
        'deposit_percent' => 20,
        'lead_time' => '8-10 weeks',
        'bonding_required' => 'TBD',
        'payment_plan' => 'Net 30',
        'next_step' => 'Send quote',
        'status_note' => 'Waiting on drawings.',
        'bid_source_urls' => ['https://mail.google.com/mail/u/0/#inbox/abc'],
        'customer_payment_date' => '2026-12-20',
        'material_payment_date' => '2026-12-10',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.project-control.create-project', $job))
        ->assertRedirect();

    $project = $job->fresh()->project;
    $project?->load(['costItems', 'paymentMilestones', 'references', 'statusUpdates', 'pricingClass']);

    expect($project)->not->toBeNull()
        ->and($project->job_code)->toBe('J-880')
        ->and($project->pricingClass?->slug)->toBe('supply_only')
        ->and($project->probability)->toBe(60)
        ->and($project->lead_time_weeks_min)->toBe(8)
        ->and($project->lead_time_weeks_max)->toBe(10)
        ->and($project->costItems)->toHaveCount(3)
        ->and($project->paymentMilestones)->toHaveCount(2)
        ->and($project->references)->toHaveCount(1)
        ->and($project->references->first()?->reference_type)->toBe('email_thread')
        ->and($project->statusUpdates)->toHaveCount(1);
});
