<?php

use App\Models\Company;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Contractor;
use App\Models\ContractorContact;
use App\Models\Lead;
use App\Models\LeadDetail;
use App\Models\LeadReminder;
use App\Models\LeadRequestItem;
use App\Models\LeadSender;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\MicrosoftGraphMailService;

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

test('leads are limited to people who can view leads', function () {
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

test('a lead saves many reminders from the form', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'source' => 'phone',
            'job_name' => 'School addition',
            'status' => 'new',
            'received_on' => '2026-12-08',
            'follow_ups' => [
                [
                    'date' => '2026-12-09',
                    'kind' => 'follow_up',
                    'type' => 'phone',
                    'subject' => 'Ask for drawings',
                    'outcome' => 'no_answer',
                    'note' => 'Call the estimator.',
                    'next_on' => '2026-12-12',
                ],
                [
                    'date' => '2026-12-15',
                    'kind' => 'reminder',
                    'type' => 'email',
                    'subject' => 'Send the introduction again',
                    'outcome' => null,
                    'note' => null,
                    'next_on' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $lead = Lead::query()->first();

    expect(LeadReminder::query()->where('lead_id', $lead->id)->count())->toBe(2);
    expect($lead->reminders()->orderBy('remind_at')->pluck('subject')->all())->toBe([
        'Ask for drawings',
        'Send the introduction again',
    ]);

    $this->actingAs($staff)
        ->get(route('admin.leads.edit', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Leads/Form')
            ->where('followUps.0.subject', 'Ask for drawings')
            ->where('followUps.0.type', 'phone')
            ->where('followUps.0.next_on', '2026-12-12')
            ->where('followUps.1.kind', 'reminder')
            ->has('followUpTypes')
            ->has('followUpOutcomes'));

    $this->actingAs($staff)
        ->patch(route('admin.leads.update', $lead), [
            'lead_sender_id' => $sender->id,
            'source' => 'phone',
            'job_name' => 'School addition',
            'status' => 'new',
            'received_on' => '2026-12-08',
            'follow_ups' => [
                [
                    'date' => '2026-12-16',
                    'kind' => 'follow_up',
                    'type' => 'meeting',
                    'subject' => 'Review the addendum',
                    'outcome' => 'waiting',
                    'note' => 'Meet at the office.',
                    'next_on' => '2026-12-18',
                ],
            ],
        ])
        ->assertRedirect();

    $saved = $lead->reminders()->first();

    expect(LeadReminder::query()->where('lead_id', $lead->id)->count())->toBe(1)
        ->and($saved->subject)->toBe('Review the addendum')
        ->and($saved->follow_up_type)->toBe('meeting')
        ->and($saved->outcome)->toBe('waiting');
});

test('a lead opens compose with the contact, the copies, and the filled letter', function () {
    $staff = leadStaff();
    $staff->forceFill(['microsoft_mailbox' => null])->save();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);
    $contractor = Contractor::query()->create(['name' => 'Lopez Builders', 'role' => 'contractor']);
    $contact = ContractorContact::query()->create([
        'contractor_id' => $contractor->id,
        'name' => 'Ada Lopez',
        'email' => 'ada@lopez.test',
    ]);
    $template = EmailTemplate::query()->create([
        'name' => 'Ask for drawings',
        'category' => 'Introduction email',
        'subject' => 'Drawings for {{lead_job_name}}',
        'body' => '<p>Hello {{lead_contact_name}}</p>',
        'is_active' => true,
        'owner_id' => $staff->id,
        'visibility' => 'organization',
    ]);
    $lead = Lead::query()->create([
        'user_id' => $staff->id,
        'lead_sender_id' => $sender->id,
        'contractor_id' => $contractor->id,
        'contractor_contact_id' => $contact->id,
        'source' => 'email',
        'job_name' => 'School addition',
        'status' => 'new',
        'received_on' => '2026-12-08',
        'email_cc' => 'Antonio Salas <asalas@cacindinc.com>',
    ]);
    $lead->details()->create([
        'label' => 'Final bid email',
        'value' => 'bids@school.test',
        'position' => 0,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.leads.show', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('mailTo', 'ada@lopez.test')
            ->where('mailCc', 'asalas@cacindinc.com, bids@school.test')
            ->where('emailTemplates.0.uuid', $template->uuid));

    $this->actingAs($staff)
        ->get(route('admin.leads.edit', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Leads/Form')
            ->missing('emailTemplates')
            ->missing('mailTo'));

    $this->actingAs($staff)
        ->get(route('mailbox.index', [
            'compose' => 1,
            'template' => $template->uuid,
            'lead' => $lead->uuid,
            'to' => 'ada@lopez.test',
            'cc' => 'asalas@cacindinc.com, bids@school.test',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Email/Index')
            ->where('emailTemplates.0.subject', 'Drawings for School addition')
            ->where('emailTemplates.0.body', '<p>Hello Ada Lopez</p>'));
});

test('send intro opens the introduction template when its category uses another name', function () {
    $staff = leadStaff();
    Company::query()->create([
        'name' => 'Harbor Doors',
        'legal_name' => 'Harbor Doors LLC',
        'is_active' => true,
    ]);
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);
    EmailTemplate::query()->create([
        'name' => 'Sales team material-only pricing request',
        'category' => 'Sales team',
        'subject' => 'Pricing',
        'body' => '<p>Pricing only</p>',
        'is_active' => true,
        'owner_id' => $staff->id,
        'visibility' => 'organization',
    ]);
    EmailTemplate::query()->create([
        'name' => 'Email Introduction',
        'category' => 'Introduction Team',
        'subject' => 'Introduction',
        'body' => '<p>Hi {{contact_first_name}}, {{sender_name}} writing for Gateway Door Systems LLC. {{referral_source}} referred your {{project_location}} {{door_type_summary}} request.</p>',
        'is_active' => true,
        'owner_id' => $staff->id,
        'visibility' => 'organization',
    ]);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'party_role' => 'subcontractor',
            'company_name' => 'Lopez Builders',
            'contact_name' => 'Ada Lopez',
            'email' => 'ada@lopez.test',
            'source' => 'phone',
            'job_name' => 'School addition',
            'city' => 'Stroudsburg',
            'status' => 'new',
            'received_on' => '2026-12-08',
        ])
        ->assertRedirect();

    $lead = Lead::query()->firstOrFail();

    expect($lead->introduction_template_id)->toBeNull();

    $response = $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'introduction']))
        ->assertOk();

    expect($response->json('template_name'))->toBe('Email Introduction');
    expect($response->json('subject'))->toBe('Harbor Doors LLC - Introduction');
    expect($response->json('from'))->toBe($staff->name.' - Harbor Doors LLC');
    expect($response->json('to'))->toBe('ada@lopez.test');
    expect($response->json('body'))->toContain('Hi Ada Lopez');
    expect($response->json('body'))->toContain('Harbor Doors LLC');
    expect($response->json('body'))->not->toContain('Gateway Door Systems');
    expect($response->json('body'))->toContain($staff->name);
    expect($response->json('body'))->toContain('PlanHub');
    expect($response->json('body'))->toContain('Stroudsburg');
    expect($response->json('body'))->toContain('School addition');
});

test('a prepared introduction email sends with the customer details and shows on the list', function () {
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
            'party_role' => 'subcontractor',
            'company_name' => 'Lopez Builders',
            'contact_name' => 'Ada Lopez',
            'email' => 'ada@lopez.test',
            'phone' => '(570) 555-0100',
            'source' => 'phone',
            'job_name' => 'School addition',
            'city' => 'Stroudsburg',
            'status' => 'new',
            'received_on' => '2026-12-08',
            'introduction_template_id' => $template->id,
        ])
        ->assertRedirect();

    $lead = Lead::query()->firstOrFail();

    $this->actingAs($staff)
        ->patch(route('admin.leads.email', $lead), [
            'kind' => 'introduction',
            'email_template_id' => $template->id,
        ])
        ->assertRedirect();

    $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'introduction']))
        ->assertOk()
        ->assertJsonPath('to', 'ada@lopez.test')
        ->assertJsonPath('subject', 'Gateway Door Systems LLC - Drawings for School addition')
        ->assertJsonPath('customer.contact', 'Ada Lopez')
        ->assertJsonPath('customer.company', 'Lopez Builders')
        ->assertJsonPath('body', '<p>Hello Ada Lopez</p>');

    $from = $staff->name.' - Gateway Door Systems LLC';

    $this->mock(MicrosoftGraphMailService::class, function ($mock) use ($from): void {
        $mock->shouldReceive('actingAs')->once()->andReturnSelf();
        $mock->shouldReceive('regarding')->once()->andReturnSelf();
        $mock->shouldReceive('sendComposed')->once()->withArgs(function (string $mailbox, array $to, string $subject, string $content, string $type, array $cc, array $bcc, string $importance, array $attachments, ?string $fromName) use ($from): bool {
            expect($mailbox)->toBe('');
            expect($to)->toBe(['ada@lopez.test']);
            expect($subject)->toBe('Drawings for School addition');
            expect($fromName)->toBe($from);

            return true;
        });
    });

    $this->actingAs($staff)
        ->post(route('admin.leads.email-send', $lead), [
            'kind' => 'introduction',
            'from' => $from,
            'to' => 'Ada Lopez <ada@lopez.test>',
            'cc' => '',
            'subject' => 'Drawings for School addition',
            'body' => '<p>Hello Ada Lopez</p>',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Introduction email sent.');

    $fresh = $lead->fresh();

    expect($fresh->status)->toBe('introduction_sent');
    expect($fresh->introduction_sent_at)->not->toBeNull();
    expect($fresh->introduction_sent_by_id)->toBe($staff->id);
    expect($fresh->follow_up_sent_at)->toBeNull();
    expect($fresh->follow_up_sent_by_id)->toBeNull();

    $this->actingAs($staff)
        ->get(route('admin.leads.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('leads.data.0.status', 'introduction_sent')
            ->where('leads.data.0.introduction_sent_at', $fresh->introduction_sent_at?->format('Y-m-d\TH:i'))
            ->where('leads.data.0.introduction_sent_by', $staff->name)
            ->where('leads.data.0.introduction_sent_type', 'Ask for drawings')
            ->where('leads.data.0.follow_up_sent_type', null)
            ->where('leads.data.0.follow_up_sent_at', null)
            ->where('leads.data.0.follow_up_sent_by', null));
});

test('a follow-up letter matches the introduction layout and records when it was sent', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'party_role' => 'subcontractor',
            'company_name' => 'Lopez Builders',
            'contact_name' => 'Ada Lopez',
            'email' => 'ada@lopez.test',
            'source' => 'phone',
            'job_name' => 'School addition',
            'city' => 'Stroudsburg',
            'status' => 'new',
            'received_on' => '2026-12-08',
        ])
        ->assertRedirect();

    $lead = Lead::query()->firstOrFail();
    $lead->update([
        'introduction_sent_at' => '2026-12-11 13:55:00',
        'introduction_sent_by_id' => $staff->id,
    ]);

    $body = $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'follow_up']))
        ->assertOk()
        ->json('body');

    expect($body)->toContain('Introduction sent')
        ->and($body)->toContain('Dec 11, 2026 · 1:55 PM')
        ->and($body)->toContain('Sent by')
        ->and($body)->toContain($staff->name)
        ->and($body)->toContain('Contract / Project')
        ->and($body)->toContain('width="40"')
        ->and($body)->not->toContain('{{');

    $lead->update([
        'introduction_sent_at' => null,
        'introduction_sent_by_id' => null,
    ]);

    $unsent = $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'follow_up']))
        ->assertOk()
        ->json('body');

    expect($unsent)->not->toContain('Introduction sent')
        ->and($unsent)->not->toContain('Sent by')
        ->and($unsent)->not->toContain('{{');
});

test('a request is split into keyword items that can be approved', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'company_name' => 'Lopez Builders',
            'source' => 'email',
            'message' => 'Need your prices for blast doors and a hollow metal frame.',
            'status' => 'new',
            'received_on' => '2026-12-11',
            'request_items' => [
                ['term' => 'Need your prices for blast doors and a hollow metal frame.', 'status' => 'approved'],
            ],
        ])
        ->assertRedirect();

    $lead = Lead::query()->first();
    $items = LeadRequestItem::query()->where('lead_id', $lead?->id)->orderBy('position')->get();

    expect($items->pluck('term')->all())->toBe([
        'Need your prices for blast doors and a hollow metal frame.',
    ])
        ->and($items->first()?->status)->toBe('approved');

    $this->actingAs($staff)
        ->get(route('admin.leads.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('leads.data.0.approved.0', 'Need your prices for blast doors and a hollow metal frame.'));

    $preview = $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'introduction']))
        ->assertOk()
        ->json('body');

    expect($preview)->toContain('Approved from the request:')
        ->and($preview)->toContain('Need your prices for blast doors and a hollow metal frame.')
        ->and($preview)->not->toContain('{{approved_request_block}}');

    $this->actingAs($staff)
        ->get(route('admin.leads.show', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('lead.request_items', fn ($rows) => collect($rows)->contains(
                fn (array $row): bool => $row['term'] === 'Need your prices for blast doors and a hollow metal frame.' && $row['status'] === 'approved',
            )));

    $this->actingAs($staff)
        ->post(route('admin.leads.request-items.decide', $lead), [
            'term' => 'Need your prices for blast doors and a hollow metal frame.',
            'status' => 'dismissed',
        ])
        ->assertRedirect();

    expect($lead->requestItems()->value('status'))->toBe('dismissed');
});

test('a selected passage can be approved when it is not a detected keyword', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'company_name' => 'Lopez Builders',
            'source' => 'phone',
            'message' => 'Please call me after 4.',
            'status' => 'new',
            'received_on' => '2026-12-11',
            'request_items' => [
                ['term' => 'after 4', 'status' => 'approved'],
            ],
        ])
        ->assertRedirect();

    $lead = Lead::query()->firstOrFail();
    $item = LeadRequestItem::query()->where('lead_id', $lead->id)->first();

    expect($item?->term)->toBe('after 4')
        ->and($item?->group_label)->toBe('Selected')
        ->and($item?->status)->toBe('approved');

    $this->actingAs($staff)
        ->get(route('admin.leads.show', $lead))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('lead.request_items.0.term', 'after 4')
            ->where('lead.request_items.0.status', 'approved')
            ->where('lead.request_items.0.group', 'Selected'));

    $preview = $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'introduction']))
        ->assertOk()
        ->json('body');

    expect($preview)->toContain('after 4')
        ->and($preview)->toContain('Approved from the request:');

    $this->actingAs($staff)
        ->post(route('admin.leads.request-items.decide', $lead), [
            'term' => 'not in the request',
            'status' => 'approved',
        ])
        ->assertSessionHasErrors('term');

    $this->actingAs($staff)
        ->post(route('admin.leads.request-items.decide', $lead), [
            'term' => 'call me',
            'status' => 'dismissed',
        ])
        ->assertRedirect();

    expect($lead->requestItems()->where('term', 'call me')->value('status'))->toBe('dismissed')
        ->and($lead->requestItems()->where('term', 'after 4')->value('status'))->toBe('approved');
});

test('a send-email template opens on the lead and does not mark the introduction as sent', function () {
    $staff = leadStaff();
    $sender = LeadSender::query()->create(['name' => 'PlanHub']);
    $template = EmailTemplate::query()->create([
        'name' => 'Pricing request',
        'category' => 'Sales team',
        'subject' => 'Prices for {{lead_job_name}}',
        'body' => '<p>Hello {{lead_contact_name}}</p>',
        'is_active' => true,
        'owner_id' => $staff->id,
        'visibility' => 'organization',
    ]);

    $this->actingAs($staff)
        ->post(route('admin.leads.store'), [
            'lead_sender_id' => $sender->id,
            'party_role' => 'subcontractor',
            'company_name' => 'Lopez Builders',
            'contact_name' => 'Ada Lopez',
            'email' => 'ada@lopez.test',
            'source' => 'phone',
            'job_name' => 'School addition',
            'status' => 'new',
            'received_on' => '2026-12-11',
        ])
        ->assertRedirect();

    $lead = Lead::query()->firstOrFail();

    $this->actingAs($staff)
        ->getJson(route('admin.leads.email-preview', ['lead' => $lead, 'kind' => 'template', 'template' => $template->id]))
        ->assertOk()
        ->assertJsonPath('template_name', 'Pricing request')
        ->assertJsonPath('to', 'ada@lopez.test')
        ->assertJsonPath('body', '<p>Hello Ada Lopez</p>');

    $this->mock(MicrosoftGraphMailService::class, function ($mock): void {
        $mock->shouldReceive('actingAs')->once()->andReturnSelf();
        $mock->shouldReceive('regarding')->once()->andReturnSelf();
        $mock->shouldReceive('sendComposed')->once()->andReturnSelf();
    });

    $this->actingAs($staff)
        ->post(route('admin.leads.email-send', $lead), [
            'kind' => 'template',
            'template_id' => $template->id,
            'from' => $staff->name,
            'to' => 'ada@lopez.test',
            'cc' => '',
            'subject' => 'Prices for School addition',
            'body' => '<p>Hello Ada Lopez</p>',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Email sent.');

    expect($lead->fresh()->status)->toBe('new')
        ->and($lead->fresh()->introduction_sent_at)->toBeNull();
});
