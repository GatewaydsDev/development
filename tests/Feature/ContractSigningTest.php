<?php

use App\Mail\ContractSigningMail;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\ClientCompany;
use App\Models\ClientPaymentTerm;
use App\Models\ContractSigning;
use App\Models\Project;
use App\Models\ProjectContract;
use App\Models\ProjectControl;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

function signingStaff(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create(['level_id' => $level->id]);
}

test('only an awarded job can be sent for signature', function () {
    $staff = signingStaff();
    $job = ProjectControl::create([
        'job_code' => 'J-880',
        'name' => 'Open bid',
        'award_status' => 'Not awarded',
        'pipeline_status' => 'active',
    ]);

    $this->actingAs($staff)
        ->post(route('admin.contract-signings.store'), [
            'project_control_id' => $job->id,
            'recipient_name' => 'Ada',
            'recipient_email' => 'ada@example.com',
            'title' => 'Open bid contract',
            'conditions' => 'Pay on time.',
            'payment_terms' => [
                ['label' => 'Deposit', 'amount' => '10.00', 'due_on' => now()->toDateString(), 'automatic' => false],
            ],
        ])
        ->assertSessionHasErrors('project_control_id');

    expect(ContractSigning::query()->count())->toBe(0);
});

test('an awarded contract can be signed and its terms are ready to pay', function () {
    Mail::fake();
    $company = ClientCompany::create(['name' => 'Acme']);
    $project = Project::create(['name' => 'Tower']);
    $project->forceFill(['client_company_id' => $company->id])->save();
    $job = ProjectControl::create([
        'job_code' => 'J-881',
        'name' => 'Tower doors',
        'customer' => 'Acme',
        'award_status' => 'Awarded',
        'pipeline_status' => 'active',
        'current_value' => 1000,
        'project_id' => $project->id,
    ]);
    $staff = signingStaff();

    $this->actingAs($staff)
        ->post(route('admin.contract-signings.store'), [
            'project_control_id' => $job->id,
            'recipient_name' => 'Ada',
            'recipient_email' => 'ada@example.com',
            'title' => 'Tower doors contract',
            'conditions' => 'Pay on time.',
            'payment_terms' => [
                ['label' => 'Deposit', 'amount' => '400.00', 'due_on' => now()->addWeek()->toDateString(), 'automatic' => true],
            ],
            'send' => true,
        ])
        ->assertRedirect();

    $signing = ContractSigning::query()->first();
    expect($signing?->status)->toBe('sent');
    Mail::assertSent(ContractSigningMail::class, fn (ContractSigningMail $mail): bool => $mail->hasTo('ada@example.com'));

    $show = URL::temporarySignedRoute('contract-signature.show', now()->addHour(), $signing);
    $this->get($show)->assertOk()->assertSee('Pay on time.');

    $this->post(URL::temporarySignedRoute('contract-signature.store', now()->addHour(), $signing), [
        'signer_name' => 'Ada Lovelace',
        'signature' => 'data:image/png;base64,iVBORw0KGgo=',
    ])->assertRedirect();

    expect($signing->fresh()?->status)->toBe('signed')
        ->and($signing->fresh()?->signer_name)->toBe('Ada Lovelace')
        ->and(ProjectContract::query()->first()?->status)->toBe('signed')
        ->and(ClientPaymentTerm::query()->first()?->label)->toBe('Deposit')
        ->and((bool) ClientPaymentTerm::query()->first()?->automatic)->toBeTrue();
});

test('a contract email can be saved as a reusable template', function () {
    $staff = signingStaff();

    $this->actingAs($staff)
        ->post(route('admin.contract-signings.email-templates.store'), [
            'name' => 'Award letter',
            'category' => 'Contract signing',
            'subject' => 'Please sign {{contract_title}}',
            'body' => '<p>Hi {{recipient_name}}</p><p><a href="{{contract_link}}">Open the contract</a></p>',
        ])
        ->assertRedirect();

    $template = EmailTemplate::query()->first();

    expect($template?->name)->toBe('Award letter')
        ->and($template?->visibility)->toBe('organization')
        ->and($template?->category)->toBe('Contract signing');

    $this->actingAs($staff)
        ->get(route('admin.contract-signings.create'))
        ->assertOk()
        ->assertSee('Award letter');
});
