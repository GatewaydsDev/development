<?php

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Contractor;
use App\Models\ContractorContact;
use App\Models\Lead;
use App\Models\LeadDetail;
use App\Models\LeadReminder;
use App\Models\LeadSender;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;

function leadStaff(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create(['level_id' => $level->id]);
}

test('a lead keeps one sender and saves the contractor contact for reuse', function () {
    $staff = leadStaff();
    $project = Project::create(['name' => 'School doors']);
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);

    $payload = [
        'lead_sender_id' => $sender->id,
        'party_role' => 'subcontractor',
        'company_name' => 'Lopez Builders',
        'contact_name' => 'Ada Lopez',
        'email' => 'ada@lopez.test',
        'phone' => '(570) 555-0100',
        'source' => 'email',
        'email_from' => 'Kern, Melissa M <Melissa.Kern@allegion.com>',
        'email_sent_at' => '2026-12-07T15:26',
        'email_to' => 'Monti Chakravarti <mchakravarti@cacindinc.com>',
        'email_cc' => 'Antonio Salas <asalas@cacindinc.com>',
        'email_subject' => 'RE: NYCDEP contract CSO-GC-SFS-OH-CP3-Construction of CSO Facilities for Gowanus Canal, bid due on 12-10-26, need your prices for BLAST DOORS when it is ready',
        'job_name' => 'School addition',
        'city' => 'Stroudsburg',
        'message' => 'Needs hollow metal doors.',
        'status' => 'new',
        'received_on' => '2026-12-08',
    ];

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), $payload)
        ->assertRedirect();

    $lead = Lead::query()->first();
    $contractor = Contractor::query()->where('name', 'Lopez Builders')->first();
    $contact = ContractorContact::query()->where('contractor_id', $contractor?->id)->first();

    expect($lead)->not->toBeNull();
    expect($lead->lead_sender_id)->toBe($sender->id);
    expect($lead->user_id)->toBe($staff->id);
    expect($lead->email_subject)->toBe('RE: NYCDEP contract CSO-GC-SFS-OH-CP3-Construction of CSO Facilities for Gowanus Canal, bid due on 12-10-26, need your prices for BLAST DOORS when it is ready');
    expect($lead->email_from)->toBe('Kern, Melissa M <Melissa.Kern@allegion.com>');
    expect($lead->email_to)->toBe('Monti Chakravarti <mchakravarti@cacindinc.com>');
    expect($lead->email_cc)->toBe('Antonio Salas <asalas@cacindinc.com>');
    expect($lead->email_sent_at?->format('Y-m-d H:i'))->toBe('2026-12-07 15:26');
    expect($lead->arrival_phone)->toBeNull();
    expect($contractor?->role)->toBe('subcontractor');
    expect($contact?->name)->toBe('Ada Lopez');
    expect($contact?->phone_number)->toBe('(570) 555-0100');
    expect($contact?->is_primary)->toBeTrue();
    expect($lead->contractor_contact_id)->toBe($contact?->id);

    $this->actingAs($staff)
        ->get(route('admin.leads.index', ['search' => 'Lopez']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Leads/Index')
            ->where('leads.data.0.sender_name', 'PlanHub')
            ->where('leads.data.0.contact_name', 'Ada Lopez')
            ->where('leads.data.0.status', 'new'));

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            ...$payload,
            'job_name' => 'Library doors',
            'contractor_id' => $contractor?->id,
        ])
        ->assertRedirect();

    expect(Contractor::query()->count())->toBe(1);
    expect(ContractorContact::query()->count())->toBe(1);
    expect(Lead::query()->where('contractor_contact_id', $contact?->id)->count())->toBe(2);

    $this->actingAs($staff)
        ->post(route('admin.leads.senders.store'), ['name' => 'Melissa'])
        ->assertRedirect();

    expect(LeadSender::query()->where('name', 'Melissa')->exists())->toBeTrue();

    $this->actingAs($staff)
        ->patch(route('admin.leads.update', $lead), [
            ...$payload,
            'status' => 'project',
            'project_id' => $project->id,
            'contractor_id' => $contractor?->id,
        ])
        ->assertRedirect(route('admin.leads.show', $lead));

    expect($lead->fresh()->status)->toBe('project');
    expect($lead->fresh()->project_id)->toBe($project->id);

    $this->actingAs($staff)
        ->delete(route('admin.leads.destroy', $lead))
        ->assertRedirect(route('admin.leads.index'));

    expect(Lead::query()->count())->toBe(1);
    expect(ContractorContact::query()->count())->toBe(1);
});

test('a lead needs the person or site that sent it', function () {
    $staff = leadStaff();

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => '',
            'source' => 'fax',
            'status' => 'new',
            'received_on' => '2026-12-08',
        ])
        ->assertSessionHasErrors(['lead_sender_id', 'source']);
});

test('leads are limited to people who can view projects', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.leads.index'))
        ->assertForbidden();
});

test('a new contractor from a lead is saved on the contractor list', function () {
    $staff = leadStaff();

    $this->actingAs($staff)
        ->post(route('admin.contractors.inline'), [
            'name' => 'Harbor Doors',
            'role' => 'subcontractor',
            'website' => 'https://harbor.test',
            'address_line_1' => '10 Dock St',
            'city' => 'Stroudsburg',
            'state' => 'pa',
            'postal_code' => '18360',
            'contacts' => [[
                'name' => 'Ada Lopez',
                'email' => 'ada@harbor.test',
                'phone_number' => '(570) 555-0100',
                'phone_type' => 'office',
                'is_primary' => true,
            ]],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $contractor = Contractor::query()->where('name', 'Harbor Doors')->first();
    $contact = $contractor?->contacts()->first();

    expect($contractor?->role)->toBe('subcontractor');
    expect($contractor?->website)->toBe('https://harbor.test');
    expect($contractor?->address_line_1)->toBe('10 Dock St');
    expect($contractor?->city)->toBe('Stroudsburg');
    expect($contractor?->state)->toBe('PA');
    expect($contractor?->postal_code)->toBe('18360');
    expect($contact?->name)->toBe('Ada Lopez');
    expect($contact?->email)->toBe('ada@harbor.test');
    expect($contact?->is_primary)->toBeTrue();

    $this->actingAs($staff)
        ->get(route('admin.leads.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Leads/Form')
            ->where('contractors.0.name', 'Harbor Doors')
            ->where('contractors.0.role', 'subcontractor')
            ->where('contractors.0.contact_name', 'Ada Lopez')
            ->where('contractors.0.email', 'ada@harbor.test')
            ->where('contractors.0.phone_number', '(570) 555-0100'));

    $this->actingAs(User::factory()->create())
        ->post(route('admin.contractors.inline'), [
            'name' => 'Other Doors',
            'role' => 'contractor',
        ])
        ->assertForbidden();
});

test('a lead keeps an introduction email and a follow-up reminder', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);
    $template = EmailTemplate::query()->create([
        'name' => 'Ask for drawings',
        'category' => 'Introduction email',
        'subject' => 'Drawings for {{lead_job_name}}',
        'body' => '<p>Hello {{lead_contact_name}}</p>',
        'is_active' => true,
        'owner_id' => $staff->id,
        'visibility' => 'organization',
    ]);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'source' => 'phone',
            'job_name' => 'School addition',
            'status' => 'new',
            'received_on' => '2026-12-08',
        ])
        ->assertRedirect();

    $lead = Lead::query()->first();

    $this->actingAs($staff)
        ->patch(route('admin.leads.email', $lead), [
            'kind' => 'introduction',
            'email_template_id' => $template->id,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($staff)
        ->post(route('admin.leads.reminders.store', $lead), [
            'kind' => 'follow_up',
            'note' => 'Ask again for the drawings.',
            'remind_at' => '2026-12-10T09:00',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($lead->fresh()->introduction_template_id)->toBe($template->id);
    expect(LeadReminder::query()->where('lead_id', $lead->id)->count())->toBe(1);

    $reminder = LeadReminder::query()->first();

    $this->actingAs($staff)
        ->get(route('admin.leads.show', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Leads/Show')
            ->where('lead.introduction_template_id', $template->id)
            ->where('reminders.0.kind', 'follow_up')
            ->where('reminders.0.note', 'Ask again for the drawings.')
            ->where('emailTemplates.0.name', 'Ask for drawings')
            ->where('emailCategories.0.name', 'Introduction email'));

    $this->actingAs($staff)
        ->delete(route('admin.leads.reminders.destroy', [$lead, $reminder]))
        ->assertRedirect();

    expect(LeadReminder::query()->count())->toBe(0);
    expect(Lead::query()->count())->toBe(1);
});

test('a lead keeps many important facts including the final bid email', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'source' => 'phone',
            'job_name' => 'School addition',
            'status' => 'new',
            'received_on' => '2026-12-08',
            'details' => [
                ['label' => 'Final bid email', 'value' => 'bids@school.test'],
                ['label' => 'Where to send the drawings', 'value' => 'Use the project folder'],
            ],
        ])
        ->assertRedirect();

    $lead = Lead::query()->first();

    expect(LeadDetail::query()->where('lead_id', $lead->id)->count())->toBe(2);
    expect($lead->details()->orderBy('position')->pluck('value')->all())->toBe([
        'bids@school.test',
        'Use the project folder',
    ]);

    $this->actingAs($staff)
        ->post(route('admin.leads.details.store', $lead), [
            'label' => 'Final bid email',
            'value' => 'not-an-email',
        ])
        ->assertSessionHasErrors('value');

    $this->actingAs($staff)
        ->get(route('admin.leads.show', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('details.0.label', 'Final bid email')
            ->where('details.0.value', 'bids@school.test')
            ->where('details.1.label', 'Where to send the drawings'));

    $first = $lead->details()->first();

    $this->actingAs($staff)
        ->delete(route('admin.leads.details.destroy', [$lead, $first]))
        ->assertRedirect();

    expect(LeadDetail::query()->count())->toBe(1);
});
