<?php

use App\Models\DailyOshaMeeting;
use App\Models\DailyOshaMeetingAttendee;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\OshaSection;
use App\Models\Project;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserLevel;
use Laravel\Sanctum\Sanctum;

function dailyMeetingUser(string $levelName): User
{
    $level = UserLevel::firstOrCreate(['name' => $levelName]);
    $level->forceFill(['permissions' => $level->defaultPermissions()])->save();

    return User::factory()->create(['level_id' => $level->id]);
}

function dailyMeetingPayload(User $foreman, Project $project, OshaSection $topic, array $overrides = []): array
{
    return array_merge([
        'meeting_date' => '2026-12-09',
        'meeting_time' => '07:00',
        'project_id' => $project->id,
        'foreman_id' => $foreman->id,
        'osha_section_id' => $topic->id,
        'notes' => 'Crew of four at the loading dock.',
        'attendees' => [[
            'employee_name' => 'Ana Silva',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
        ]],
    ], $overrides);
}

test('daily osha meetings save signatures and stay on the listing', function () {
    $admin = dailyMeetingUser(UserLevel::ADMIN);
    $foreman = dailyMeetingUser(UserLevel::FOREMAN);
    $project = Project::create(['name' => 'Dock doors', 'created_by' => $admin->id]);
    $topic = OshaSection::create([
        'title' => 'Portable and Extension Ladders',
        'osha_code' => '1926.1053',
        'content' => '<p>Inspect the ladder.</p>',
        'installation_types' => ['Overhead Doors'],
        'is_active' => true,
        'created_by' => $admin->id,
    ]);
    $employee = Employee::create([
        'first_name' => 'Ana',
        'last_name' => 'Silva',
        'email' => 'ana-meeting@example.com',
        'employment_status' => Employee::STATUS_ACTIVE,
        'foreman_user_id' => $foreman->id,
    ]);

    Sanctum::actingAs($admin);
    $this->postJson('/api/daily-osha-meetings', [])->assertUnprocessable();

    $created = $this->postJson('/api/daily-osha-meetings', dailyMeetingPayload($foreman, $project, $topic, [
        'attendees' => [[
            'employee_id' => $employee->id,
            'employee_name' => 'Ana Silva',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
        ]],
    ]))->assertCreated()
        ->assertJsonPath('data.project_name', 'Dock doors')
        ->assertJsonPath('data.topic_title', 'Portable and Extension Ladders')
        ->assertJsonPath('data.installation_type', 'Overhead Doors')
        ->assertJsonPath('data.attendee_count', 1)
        ->assertJsonPath('data.attendees.0.employee_name', 'Ana Silva')
        ->assertJsonPath('data.attendees.0.signature_data', 'data:image/png;base64,iVBORw0KGgo=')
        ->assertJsonPath('data.foreman_name', 'Ana Silva')
        ->assertJsonPath('data.crew.0', 'Ana Silva');

    $uuid = $created->json('data.uuid');
    $meeting = DailyOshaMeeting::query()->firstOrFail();

    $this->getJson('/api/daily-osha-meetings?search=Ana&project_id='.$project->id)
        ->assertOk()
        ->assertJsonPath('data.0.uuid', $uuid)
        ->assertJsonPath('data.0.signed_count', 1);

    $helper = Employee::create([
        'first_name' => 'Luis',
        'last_name' => 'Ortega',
        'email' => 'luis-meeting@example.com',
        'employment_status' => Employee::STATUS_ACTIVE,
        'job_title' => 'Helper',
    ]);
    $helper->skills()->attach(Skill::create(['name' => 'Rigging']));

    $this->patchJson('/api/daily-osha-meetings/'.$uuid, [
        'notes' => 'Added the second signature.',
        'attendees' => [[
            'id' => $meeting->attendees()->first()->id,
            'employee_id' => $employee->id,
            'employee_name' => 'Ana Silva',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
        ], [
            'employee_id' => $helper->id,
            'employee_name' => 'Luis Ortega',
            'signature_data' => 'data:image/svg+xml;base64,PHN2Zy8+',
        ]],
    ])->assertOk()
        ->assertJsonPath('data.notes', 'Added the second signature.')
        ->assertJsonPath('data.attendee_count', 2)
        ->assertJsonPath('data.crew.0', 'Ana Silva')
        ->assertJsonPath('data.crew.1', 'Luis Ortega')
        ->assertJsonPath('data.foreman_name', 'Ana Silva');

    $this->getJson('/api/daily-osha-meetings?search=Luis')
        ->assertOk()
        ->assertJsonPath('data.0.uuid', $uuid)
        ->assertJsonPath('data.0.crew.1.name', 'Luis Ortega')
        ->assertJsonPath('data.0.crew.1.position', 'Helper')
        ->assertJsonPath('data.0.crew.1.skills.0', 'Rigging')
        ->assertJsonPath('data.0.foreman_name', 'Ana Silva');

    $this->postJson('/api/daily-osha-meetings/'.$uuid.'/attendees', [
        'employee_name' => 'Site visitor',
        'signature_data' => 'data:image/png;base64,visitor',
    ])->assertCreated()
        ->assertJsonPath('data.employee_name', 'Site visitor');

    expect(DailyOshaMeetingAttendee::query()->count())->toBe(3);

    $visitor = DailyOshaMeetingAttendee::query()->where('employee_name', 'Site visitor')->firstOrFail();
    $this->deleteJson('/api/daily-osha-meetings/'.$uuid.'/attendees/'.$visitor->id)
        ->assertOk()
        ->assertJsonPath('deleted', true);

    expect(DailyOshaMeetingAttendee::query()->count())->toBe(2);

    $this->deleteJson('/api/daily-osha-meetings/'.$meeting->id)
        ->assertOk()
        ->assertJsonPath('deleted', true);

    expect(DailyOshaMeeting::query()->count())->toBe(0)
        ->and(DailyOshaMeetingAttendee::query()->count())->toBe(0);

    $this->getJson('/api/daily-osha-meetings/'.$uuid)->assertNotFound();
});

test('a foreman records only their own daily meeting', function () {
    $admin = dailyMeetingUser(UserLevel::ADMIN);
    $foreman = dailyMeetingUser(UserLevel::FOREMAN);
    $other = dailyMeetingUser(UserLevel::FOREMAN);
    $project = Project::create(['name' => 'Lobby doors', 'created_by' => $admin->id]);
    $topic = OshaSection::create([
        'title' => 'Hand and Power Tools',
        'osha_code' => '1926.300',
        'content' => '<p>Keep the guard on.</p>',
        'installation_types' => ['Doors'],
        'is_active' => true,
    ]);

    Sanctum::actingAs($foreman);
    $this->postJson('/api/daily-osha-meetings', dailyMeetingPayload($other, $project, $topic))
        ->assertCreated()
        ->assertJsonPath('data.foreman_id', $foreman->id);

    $uuid = DailyOshaMeeting::query()->firstOrFail()->uuid;

    Sanctum::actingAs($other);
    $this->getJson('/api/daily-osha-meetings/'.$uuid)->assertNotFound();
    $this->getJson('/api/daily-osha-meetings')->assertOk()->assertJsonCount(0, 'data');

    $this->actingAs(dailyMeetingUser(UserLevel::USER))
        ->get(route('admin.osha-meetings.index'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.osha-meetings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('meetings.data', 1)
            ->where('meetings.data.0.project_name', 'Lobby doors')
            ->where('meetings.data.0.crew.0.name', 'Ana Silva')
            ->where('meetings.data.0.foreman_name', 'Ana Silva'));
});

test('editing a daily meeting opens the saved signatures and updates the log', function () {
    $admin = dailyMeetingUser(UserLevel::ADMIN);
    $foreman = dailyMeetingUser(UserLevel::FOREMAN);
    $project = Project::create(['name' => 'Dock doors', 'created_by' => $admin->id]);
    $topic = OshaSection::create([
        'title' => 'Portable and Extension Ladders',
        'osha_code' => '1926.1053',
        'content' => '<p>Inspect the ladder.</p>',
        'installation_types' => ['Overhead Doors'],
        'is_active' => true,
        'created_by' => $admin->id,
    ]);

    Sanctum::actingAs($admin);
    $created = $this->postJson('/api/daily-osha-meetings', dailyMeetingPayload($foreman, $project, $topic))
        ->assertCreated();
    $uuid = $created->json('data.uuid');

    $this->actingAs($admin)
        ->get(route('admin.osha-meetings.edit', $uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/OshaMeetings/Edit')
            ->where('meeting.uuid', $uuid)
            ->where('meeting.meeting_date', '2026-12-09')
            ->where('meeting.meeting_time', '07:00')
            ->where('meeting.project_id', $project->id)
            ->where('meeting.foreman_id', $foreman->id)
            ->where('meeting.osha_section_id', $topic->id)
            ->where('meeting.notes', 'Crew of four at the loading dock.')
            ->where('meeting.attendees.0.employee_name', 'Ana Silva')
            ->where('meeting.attendees.0.signature_data', 'data:image/png;base64,iVBORw0KGgo='));

    $this->actingAs($admin)
        ->patch(route('admin.osha-meetings.update', $uuid), [
            'meeting_date' => '2026-12-10',
            'meeting_time' => '08:30',
            'project_id' => $project->id,
            'foreman_id' => $foreman->id,
            'osha_section_id' => $topic->id,
            'installation_type' => 'Overhead Doors',
            'notes' => 'Updated the dock talk.',
            'attendees' => [[
                'id' => $created->json('data.attendees.0.id'),
                'employee_name' => 'Ana Silva',
                'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
            ]],
        ])
        ->assertRedirect(route('admin.osha-meetings.index'))
        ->assertSessionHas('success', 'Daily OSHA meeting updated.');

    $this->actingAs($admin)
        ->get(route('admin.osha-meetings.show', $uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('meeting.notes', 'Updated the dock talk.')
            ->where('meeting.meeting_date', '2026-12-10')
            ->where('meeting.meeting_time', '08:30')
            ->where('meeting.attendees.0.employee_name', 'Ana Silva'));

    $this->actingAs($admin)
        ->post(route('admin.osha-meetings.store'), dailyMeetingPayload($foreman, $project, $topic, [
            'meeting_date' => '2026-12-11',
        ]))
        ->assertRedirect(route('admin.osha-meetings.index'))
        ->assertSessionHas('success', 'Daily OSHA meeting saved.');
});

test('the meeting crew comes from the work schedule for that project and date', function () {
    $foreman = dailyMeetingUser(UserLevel::FOREMAN);
    $other = dailyMeetingUser(UserLevel::FOREMAN);
    $project = Project::create(['name' => 'Hangar doors', 'created_by' => $foreman->id]);
    $ana = Employee::create([
        'first_name' => 'Ana',
        'last_name' => 'Silva',
        'email' => 'ana-crew@example.com',
        'employment_status' => Employee::STATUS_ACTIVE,
    ]);
    $luis = Employee::create([
        'first_name' => 'Luis',
        'last_name' => 'Ortega',
        'email' => 'luis-crew@example.com',
        'employment_status' => Employee::STATUS_ACTIVE,
    ]);
    $schedule = EmployeeWorkSchedule::create([
        'project_id' => $project->id,
        'starts_on' => '2026-12-09',
        'ends_on' => '2026-12-11',
        'status' => EmployeeWorkSchedule::STATUS_ACTIVE,
        'foreman_user_id' => $foreman->id,
    ]);
    $schedule->employees()->attach([$ana->id, $luis->id]);

    Sanctum::actingAs($foreman);
    $this->getJson('/api/daily-osha-meetings/crew?project_id='.$project->id.'&date=2026-12-10')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['employee_id' => $ana->id, 'employee_name' => 'Ana Silva'])
        ->assertJsonFragment(['employee_id' => $luis->id, 'employee_name' => 'Luis Ortega']);

    $this->getJson('/api/daily-osha-meetings/crew?project_id='.$project->id.'&date=2026-12-12')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->actingAs($foreman)
        ->getJson(route('admin.osha-meetings.crew', ['project_id' => $project->id, 'date' => '2026-12-10']))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    Sanctum::actingAs($other);
    $this->getJson('/api/daily-osha-meetings/crew?project_id='.$project->id.'&date=2026-12-10')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
