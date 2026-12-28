<?php

use App\Models\ClientCompany;
use App\Models\ClientPayment;
use App\Models\ClientPaymentMethod;
use App\Models\ClientPaymentTerm;
use App\Models\Project;
use App\Models\ProjectContract;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function contractStaff(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create(['level_id' => $level->id]);
}

function contractProject(ClientCompany $company): Project
{
    $project = Project::create(['name' => 'Tower A']);
    $project->forceFill(['client_company_id' => $company->id])->save();

    return $project;
}

test('a signed contract sends its payment terms to the client', function () {
    $company = ClientCompany::create(['name' => 'Acme']);
    $project = contractProject($company);
    $staff = contractStaff();
    $manager = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::CLIENT_MANAGER])->id,
    ]);
    $manager->level?->forceFill(['permissions' => $manager->level->defaultPermissions()])->save();
    $company->users()->attach($manager->id, ['is_master' => false, 'all_projects' => true]);

    $this->actingAs($staff)
        ->post(route('admin.contracts.store'), [
            'project_id' => $project->id,
            'title' => 'Door contract',
            'status' => 'draft',
            'signed_on' => '',
            'notes' => 'Deposit then final.',
            'terms' => [
                ['label' => 'Deposit', 'amount' => '1000.00', 'due_on' => now()->addWeek()->toDateString(), 'automatic' => true],
                ['label' => 'Final', 'amount' => '2500.50', 'due_on' => now()->addMonth()->toDateString(), 'automatic' => false],
            ],
        ])
        ->assertRedirect();

    $contract = ProjectContract::query()->first();
    expect($contract)->not->toBeNull()
        ->and($contract?->status)->toBe('draft')
        ->and(ClientPaymentTerm::query()->count())->toBe(2);

    $this->actingAs($manager)
        ->get(route('portal.payments.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('terms', []));

    $this->actingAs($staff)
        ->patch(route('admin.contracts.update', $contract), [
            'project_id' => $project->id,
            'title' => 'Door contract',
            'status' => 'signed',
            'signed_on' => now()->toDateString(),
            'notes' => 'Deposit then final.',
            'terms' => ClientPaymentTerm::query()->orderBy('id')->get()->map(fn (ClientPaymentTerm $term): array => [
                'uuid' => $term->uuid,
                'label' => $term->label,
                'amount' => number_format((float) $term->amount, 2, '.', ''),
                'due_on' => $term->due_on?->toDateString(),
                'automatic' => (bool) $term->automatic,
            ])->all(),
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->get(route('portal.payments.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('terms.0.label', 'Deposit')
            ->where('terms.0.automatic', true)
            ->where('terms.1.label', 'Final'));

    $this->actingAs($manager)
        ->get(route('portal.projects.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('contracts.0.title', 'Door contract'));
});

test('a client can pay a signed contract term and the contract stays', function () {
    config([
        'authorize_net.api_login_id' => 'login',
        'authorize_net.transaction_key' => 'secret',
        'authorize_net.public_client_key' => 'public',
        'authorize_net.environment' => 'sandbox',
    ]);
    Http::fake([
        '*' => Http::response([
            'messages' => ['resultCode' => 'Ok'],
            'transactionResponse' => [
                'responseCode' => '1',
                'transId' => 'txn-term',
                'messages' => [['description' => 'Approved']],
            ],
        ]),
    ]);

    $company = ClientCompany::create(['name' => 'Acme']);
    $project = contractProject($company);
    $staff = contractStaff();
    $manager = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::CLIENT_MANAGER])->id,
    ]);
    $manager->level?->forceFill(['permissions' => $manager->level->defaultPermissions()])->save();
    $company->users()->attach($manager->id, ['is_master' => false, 'all_projects' => true]);
    ClientPaymentMethod::query()->create([
        'client_company_id' => $company->id,
        'customer_profile_id' => '999',
        'payment_profile_id' => '888',
        'brand' => 'Visa',
        'last4' => '1111',
    ]);

    $this->actingAs($staff)->post(route('admin.contracts.store'), [
        'project_id' => $project->id,
        'title' => 'Door contract',
        'status' => 'signed',
        'signed_on' => now()->toDateString(),
        'terms' => [
            ['label' => 'Deposit', 'amount' => '40.00', 'due_on' => now()->toDateString(), 'automatic' => false],
        ],
    ])->assertRedirect();

    $term = ClientPaymentTerm::query()->first();

    $this->actingAs($manager)
        ->post(route('portal.payments.terms.pay', $term))
        ->assertRedirect();

    expect($term->fresh()?->status)->toBe('paid')
        ->and(ClientPayment::query()->first()?->transaction_id)->toBe('txn-term');

    $this->actingAs($staff)
        ->delete(route('admin.contracts.destroy', ProjectContract::query()->first()))
        ->assertSessionHasErrors('contract');

    expect(ProjectContract::query()->count())->toBe(1);
});
