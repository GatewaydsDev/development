<?php

use App\Mail\ContractSigningMail;
use App\Models\ContractSigning;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserActivityArchive;
use App\Models\UserLevel;
use App\Services\UserActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

test('sign-in attempts store the identifier, address, and browser', function () {
    $user = User::factory()->create();

    $this->withHeader('User-Agent', 'AuditBrowser/1.0')
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
        ->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

    $failure = UserActivity::query()->where('action', 'failed sign-in')->first();

    expect($failure->user_id)->toBe($user->id)
        ->and($failure->ip_address)->toBe('203.0.113.11')
        ->and($failure->user_agent)->toContain('AuditBrowser/1.0')
        ->and($failure->metadata['identifier'])->toBe($user->email);

    $this->post('/login', [
        'email' => 'missing-person@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $unknown = UserActivity::query()
        ->where('action', 'failed sign-in')
        ->whereNull('user_id')
        ->first();

    expect($unknown)->not->toBeNull()
        ->and($unknown->metadata['email'])->toBe('missing-person@example.com');

    $this->withHeader('User-Agent', 'AuditBrowser/1.0')
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

    $success = UserActivity::query()->where('action', 'logged in')->first();

    expect($success)->not->toBeNull()
        ->and($success->user_id)->toBe($user->id)
        ->and($success->ip_address)->toBe('203.0.113.10')
        ->and($success->user_agent)->toContain('AuditBrowser/1.0')
        ->and($success->metadata['email'])->toBe($user->email)
        ->and($success->occurred_at)->not->toBeNull();
});

test('role changes keep the previous value, the new value, and the actor', function () {
    $from = UserLevel::firstOrCreate(['name' => 'Audit From Level']);
    $to = UserLevel::firstOrCreate(['name' => 'Audit To Level']);
    $actor = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
    ]);
    $member = User::factory()->create();
    $member->forceFill(['level_id' => $from->id])->saveQuietly();

    $this->actingAs($actor);

    $member->level_id = $to->id;
    $member->save();

    $activity = UserActivity::query()
        ->where('event_type', UserActivity::TYPE_PERMISSION_CHANGED)
        ->where('subject_id', $member->id)
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->user_id)->toBe($actor->id)
        ->and($activity->metadata['actor_id'])->toBe($actor->id)
        ->and($activity->metadata['changes']['level_id']['from'])->toBe($from->id)
        ->and($activity->metadata['changes']['level_id']['to'])->toBe($to->id);
});

test('outgoing mail records the recipient and subject without the message body', function () {
    $sender = User::factory()->create();
    $this->actingAs($sender);

    Mail::raw('The full letter stays out of the audit.', function ($message): void {
        $message->to('buyer@gateway-ds.com')->subject('Door schedule');
    });

    $activity = UserActivity::query()->where('event_type', UserActivity::TYPE_EMAIL_SENT)->first();

    expect($activity)->not->toBeNull()
        ->and($activity->user_id)->toBe($sender->id)
        ->and($activity->metadata['recipients'])->toBe(['buyer@gateway-ds.com'])
        ->and($activity->metadata['subject'])->toBe('Door schedule')
        ->and(json_encode($activity->metadata))->not->toContain('full letter');
});

test('a contract email records the signing record and template', function () {
    $sender = User::factory()->create();
    $signing = new ContractSigning;
    $signing->id = 42;
    $this->actingAs($sender);

    Mail::to('owner@gateway-ds.com')->send(
        (new ContractSigningMail('Please sign', '<p>Sign the contract.</p>'))
            ->withSymfonyMessage(function (\Symfony\Component\Mime\Email $email) use ($signing): void {
                $email->getHeaders()->addTextHeader('X-Gateway-Audit-Model', $signing::class);
                $email->getHeaders()->addTextHeader('X-Gateway-Audit-Id', (string) $signing->id);
                $email->getHeaders()->addTextHeader('X-Gateway-Audit-Template', 'contract-signing');
            }),
    );

    $activity = UserActivity::query()->where('metadata->template', 'contract-signing')->first();

    expect($activity)->not->toBeNull()
        ->and($activity->subject_type)->toBe(ContractSigning::class)
        ->and($activity->subject_id)->toBe(42)
        ->and($activity->metadata['recipients'])->toBe(['owner@gateway-ds.com'])
        ->and(json_encode($activity->metadata))->not->toContain('Sign the contract');
});

test('a private file preview records the record, person, address, and time', function () {
    $actor = User::factory()->create();
    $record = User::factory()->create();
    $request = Request::create('/drawings/1', 'GET', [], [], [], [
        'REMOTE_ADDR' => '203.0.113.20',
        'HTTP_USER_AGENT' => 'FileAudit/2',
    ]);

    app(UserActivityLogger::class)->logFileAccess($actor, $request, 'preview', $record);

    $activity = UserActivity::query()->where('event_type', UserActivity::TYPE_FILE_ACCESS)->first();

    expect($activity)->not->toBeNull()
        ->and($activity->user_id)->toBe($actor->id)
        ->and($activity->subject_type)->toBe(User::class)
        ->and($activity->subject_id)->toBe($record->id)
        ->and($activity->ip_address)->toBe('203.0.113.20')
        ->and($activity->user_agent)->toContain('FileAudit/2')
        ->and($activity->occurred_at)->not->toBeNull();
});

test('audit rows cannot be edited or deleted through the application', function () {
    $adminLevel = UserLevel::firstOrCreate(['name' => UserLevel::ADMIN]);
    $admin = User::factory()->create(['level_id' => $adminLevel->id]);
    $activity = UserActivity::create([
        'user_id' => $admin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'page_name' => 'Dashboard',
        'occurred_at' => now(),
    ]);
    $archive = UserActivityArchive::create([
        'activity_id' => $activity->id,
        'user_id' => $admin->id,
        'event_type' => UserActivity::TYPE_PAGE_VIEW,
        'action' => 'viewed page',
        'occurred_at' => now(),
        'archived_at' => now(),
    ]);

    expect(Gate::forUser($admin)->allows('update', $activity))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $archive))->toBeFalse()
        ->and(fn () => $activity->update(['action' => 'tampered']))->toThrow(RuntimeException::class)
        ->and(fn () => $activity->delete())->toThrow(RuntimeException::class)
        ->and(fn () => $archive->delete())->toThrow(RuntimeException::class);

    $this->assertDatabaseHas('user_activities', ['id' => $activity->id, 'action' => 'viewed page']);
});

test('the dependency check reports a missing composer binary without failing', function () {
    $this->artisan('security:audit', ['--binary' => '/tmp/gateway-composer-missing'])
        ->assertSuccessful();
});
