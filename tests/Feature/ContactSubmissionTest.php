<?php

use App\Mail\ContactSubmissionReceived;
use App\Models\Company;
use App\Models\ContactSubmission;
use App\Models\User;
use App\Models\UserLevel;
use App\Notifications\NewContactSubmissionNotification;
use App\Services\MicrosoftGraphMailService;
use App\Services\TwilioSmsService;
use Inertia\Testing\AssertableInertia as Assert;

function fakeMicrosoftGraphMail(): MicrosoftGraphMailService
{
    $fake = new class extends MicrosoftGraphMailService
    {
        /**
         * @var array<int, array{to: string, subject: string, html: string, replyTo: ?string}>
         */
        public array $messages = [];

        public function send(
            string $to,
            string $subject,
            string $html,
            ?string $replyTo = null
        ): void {
            $this->messages[] = compact('to', 'subject', 'html', 'replyTo');
        }
    };

    app()->instance(MicrosoftGraphMailService::class, $fake);

    return $fake;
}

test('contact form submissions are saved before notifications are sent', function () {
    $mail = fakeMicrosoftGraphMail();

    config(['contact.recipient' => 'leads@gatewaydoors.test']);

    $this
        ->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_USER_AGENT' => 'Gateway Browser',
        ])
        ->post(route('contact.store'), [
            'name' => 'Jane Builder',
            'email' => 'jane@example.com',
            'phone_number' => '555-123-4567',
            'organization' => 'Builder Co',
            'project_type' => 'blast',
            'message' => 'We need a secure specialty door installation.',
            'source_url' => url('/#quote'),
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    $submission = ContactSubmission::query()
        ->where('email', 'jane@example.com')
        ->firstOrFail();

    expect($submission->name)->toBe('Jane Builder')
        ->and($submission->phone_number)->toBe('555-123-4567')
        ->and($submission->organization)->toBe('Builder Co')
        ->and($submission->project_type)->toBe('blast')
        ->and($submission->message)->toBe('We need a secure specialty door installation.')
        ->and($submission->source_url)->toBe(url('/#quote'))
        ->and($submission->ip_address)->toBe('203.0.113.10')
        ->and($submission->user_agent)->toBe('Gateway Browser');

    expect($mail->messages)->toHaveCount(1)
        ->and($mail->messages[0]['to'])->toBe('leads@gatewaydoors.test')
        ->and($mail->messages[0]['replyTo'])->toBe('jane@example.com')
        ->and($mail->messages[0]['subject'])->toBe(
            'New secure door contact request from Jane Builder',
        )
        ->and($mail->messages[0]['html'])->toContain('Jane Builder')
        ->and($mail->messages[0]['html'])->toContain('We need a secure specialty door installation.');
});

test('contact notifications fall back to the active company email', function () {
    $mail = fakeMicrosoftGraphMail();

    config([
        'contact.recipient' => null,
        'services.microsoft.mail_from' => null,
    ]);

    Company::create([
        'name' => 'Gateway Door Systems',
        'email' => 'office@gatewaydoors.test',
        'is_active' => true,
    ]);

    $this
        ->post(route('contact.store'), [
            'name' => 'Alex Owner',
            'email' => 'alex@example.com',
            'phone_number' => '',
            'organization' => '',
            'project_type' => '',
            'message' => 'Please contact me about a door project.',
            'source_url' => 'https://gatewaydoors.test/',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    expect($mail->messages)->toHaveCount(1)
        ->and($mail->messages[0]['to'])->toBe('office@gatewaydoors.test')
        ->and($mail->messages[0]['replyTo'])->toBe('alex@example.com');
});

test('contact emails fall back to the microsoft mailbox when no company email is set', function () {
    $mail = fakeMicrosoftGraphMail();

    config([
        'contact.recipient' => null,
        'services.microsoft.mail_from' => 'sales@gateway-ds.com',
    ]);

    $this
        ->post(route('contact.store'), [
            'name' => 'Riley Buyer',
            'email' => 'riley@example.com',
            'phone_number' => '',
            'organization' => '',
            'project_type' => '',
            'message' => 'Please contact me about a door project.',
            'source_url' => 'https://gatewaydoors.test/',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    expect($mail->messages)->toHaveCount(1)
        ->and($mail->messages[0]['to'])->toBe('sales@gateway-ds.com')
        ->and($mail->messages[0]['replyTo'])->toBe('riley@example.com');
});

test('contact emails go to the sales mailbox even when a company email is saved', function () {
    $mail = fakeMicrosoftGraphMail();

    config(['contact.recipient' => 'sales@gateway-ds.com']);

    Company::create([
        'name' => 'Gateway Door Systems',
        'email' => 'company@gatewaydoors.test',
        'is_active' => true,
    ]);

    $this
        ->post(route('contact.store'), [
            'name' => 'Taylor Architect',
            'email' => 'taylor@example.com',
            'phone_number' => '',
            'organization' => 'Architecture Co',
            'project_type' => 'generalInquiry',
            'message' => 'Please contact me about a secure door project.',
            'source_url' => 'https://gatewaydoors.test/',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true)
        ->assertSessionHas('contact.status', 'Your message has been sent to Gateway Door Systems.');

    expect($mail->messages)->toHaveCount(1)
        ->and($mail->messages[0]['to'])->toBe('sales@gateway-ds.com')
        ->and($mail->messages[0]['replyTo'])->toBe('taylor@example.com');
});

test('a quote is sent with the saved sales microsoft account', function () {
    $capture = new stdClass;
    $capture->messages = [];
    $capture->actorId = null;

    $mail = new class($capture) extends MicrosoftGraphMailService
    {
        public function __construct(public stdClass $capture) {}

        public function actingAs(?User $user): self
        {
            $copy = parent::actingAs($user);
            $copy->capture->actorId = $user?->id;

            return $copy;
        }

        public function send(
            string $to,
            string $subject,
            string $html,
            ?string $replyTo = null
        ): void {
            $this->capture->messages[] = compact('to', 'subject', 'html', 'replyTo');
        }
    };
    app()->instance(MicrosoftGraphMailService::class, $mail);

    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $sales = User::factory()->create([
        'level_id' => $level->id,
        'microsoft_mailbox' => 'sales@gateway-ds.com',
        'microsoft_client_secret' => 'working-sales-secret~',
    ]);

    config(['contact.recipient' => 'sales@gateway-ds.com']);

    $this
        ->post(route('contact.store'), [
            'name' => 'Casey Buyer',
            'email' => 'casey@example.com',
            'phone_number' => '',
            'organization' => '',
            'project_type' => '',
            'message' => 'Please send a quote for a secure door.',
            'source_url' => 'https://gatewaydoors.test/',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    expect($capture->actorId)->toBe($sales->id)
        ->and($capture->messages)->toHaveCount(1)
        ->and($capture->messages[0]['to'])->toBe('sales@gateway-ds.com')
        ->and($capture->messages[0]['replyTo'])->toBe('casey@example.com')
        ->and($capture->messages[0]['html'])->toContain('Please send a quote for a secure door.');
});

test('the quote email keeps a single tag for the mailer', function () {
    $submission = ContactSubmission::create([
        'name' => 'Casey Buyer',
        'email' => 'casey@example.com',
        'message' => 'Please send a quote for a secure door.',
        'source_url' => 'https://gatewaydoors.test/',
    ]);

    expect((new ContactSubmissionReceived($submission))->envelope()->tags)->toBe([
        'contact-request',
    ]);
});

test('contact form notifications go only to the sales mailbox user', function () {
    fakeMicrosoftGraphMail();
    config([
        'contact.recipient' => 'sales@gateway-ds.com',
        'services.microsoft.mail_from' => 'sales@gateway-ds.com',
    ]);

    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $sales = User::factory()->create([
        'name' => 'Melissa',
        'level_id' => $superAdminLevel->id,
        'microsoft_mailbox' => 'sales@gateway-ds.com',
    ]);
    $larry = User::factory()->create([
        'name' => 'Larry Deminski',
        'level_id' => $superAdminLevel->id,
        'microsoft_mailbox' => 'larryd@gateway-ds.com',
    ]);

    $this
        ->post(route('contact.store'), [
            'name' => 'Morgan Security',
            'email' => 'morgan@example.com',
            'phone_number' => '555-5000',
            'organization' => 'Security Co',
            'project_type' => 'forcedEntryDoors',
            'message' => 'We need forced entry door help.',
            'source_url' => 'https://gatewaydoors.test/',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    expect($sales->unreadNotifications()->count())->toBe(1)
        ->and($larry->unreadNotifications()->count())->toBe(0);

    $notification = $sales->unreadNotifications()->firstOrFail();

    expect($notification->data['title'])->toBe('New contact request')
        ->and($notification->data['name'])->toBe('Morgan Security')
        ->and($notification->data['email'])->toBe('morgan@example.com')
        ->and($notification->data['message'])->toBe('We need forced entry door help.');
});

test('validated contact form submissions send sms notifications', function () {
    fakeMicrosoftGraphMail();
    config([
        'contact.recipient' => 'leads@gatewaydoors.test',
        'services.twilio.to' => '+15551234567',
    ]);
    $fakeSms = new class extends TwilioSmsService
    {
        /**
         * @var array<int, array{to: string, message: string}>
         */
        public array $messages = [];

        public function send(string $to, string $message): void
        {
            $this->messages[] = compact('to', 'message');
        }
    };

    $this->app->instance(TwilioSmsService::class, $fakeSms);

    $this
        ->post(route('contact.store'), [
            'name' => 'Sam Contractor',
            'email' => 'sam@example.com',
            'phone_number' => '555-7000',
            'organization' => 'Contractor Co',
            'project_type' => 'blast',
            'message' => 'Please send information about blast doors.',
            'source_url' => 'https://gatewaydoors.test/',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    expect($fakeSms->messages)->toHaveCount(1)
        ->and($fakeSms->messages[0]['to'])->toBe('+15551234567')
        ->and($fakeSms->messages[0]['message'])->toContain('New Gateway contact form submission.')
        ->and($fakeSms->messages[0]['message'])->toContain('Sam Contractor')
        ->and($fakeSms->messages[0]['message'])->toContain('sam@example.com');
});

test('users can mark their contact notifications as read', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $superAdmin = User::factory()->create([
        'level_id' => $superAdminLevel->id,
    ]);

    ContactSubmission::create([
        'name' => 'Taylor Contact',
        'email' => 'taylor@example.com',
        'message' => 'Please review this contact request.',
    ]);

    $submission = ContactSubmission::query()->firstOrFail();
    $superAdmin->notify(
        new NewContactSubmissionNotification($submission)
    );

    $notification = $superAdmin->unreadNotifications()->firstOrFail();

    $this->actingAs($superAdmin)
        ->post(route('notifications.read', $notification->id))
        ->assertRedirect();

    expect($superAdmin->fresh()->unreadNotifications()->count())->toBe(0);
});

test('users can list open update and delete their notifications', function () {
    $superAdminLevel = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $superAdmin = User::factory()->create([
        'level_id' => $superAdminLevel->id,
    ]);
    $submission = ContactSubmission::create([
        'name' => 'Jordan Lead',
        'email' => 'jordan@example.com',
        'message' => 'Please send information about blast doors.',
    ]);

    $superAdmin->notify(new NewContactSubmissionNotification($submission));

    $notification = $superAdmin->unreadNotifications()->firstOrFail();

    $this->actingAs($superAdmin)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Notifications/Index')
            ->has('notifications.data', 1)
            ->where('notifications.data.0.email', 'jordan@example.com')
        );

    $this->actingAs($superAdmin)
        ->get(route('notifications.show', $notification->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Notifications/Show')
            ->where('notification.email', 'jordan@example.com')
            ->where('notification.isRead', true)
        );

    $this->actingAs($superAdmin)
        ->patch(route('notifications.update', $notification->id), [
            'read' => false,
        ])
        ->assertRedirect();

    expect($notification->fresh()->unread())->toBeTrue();

    $this->actingAs($superAdmin)
        ->delete(route('notifications.destroy', $notification->id))
        ->assertRedirect(route('notifications.index', absolute: false));

    expect($superAdmin->notifications()->count())->toBe(0);
});

test('notification center access can be granted to a user level', function () {
    $level = UserLevel::firstOrCreate(['name' => 'Notification Manager']);
    $level->forceFill([
        'permissions' => [
            ...$level->defaultPermissions(),
            'manage-notifications' => true,
        ],
    ])->save();
    $user = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->get(route('notifications.index'))
        ->assertOk();
});

test('users without notification access cannot open the notification center', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::USER]);
    $user = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->get(route('notifications.index'))
        ->assertForbidden();
});

test('a quote request drops injected line breaks and outside links', function () {
    $mail = fakeMicrosoftGraphMail();
    config(['contact.recipient' => 'leads@gatewaydoors.test']);

    $this
        ->post(route('contact.store'), [
            'name' => "Jane\r\nBcc: bad@evil.test",
            'email' => 'jane@example.com',
            'message' => "Need a door.\n<script>alert(1)</script>",
            'source_url' => 'https://evil.example/phish',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    $submission = ContactSubmission::query()->where('email', 'jane@example.com')->firstOrFail();

    expect($submission->name)->toBe('Jane Bcc: bad@evil.test')
        ->and($submission->name)->not->toContain("\n")
        ->and($submission->message)->toBe("Need a door.\nalert(1)")
        ->and($submission->source_url)->toBeNull()
        ->and($mail->messages[0]['subject'])->toBe('New secure door contact request from Jane Bcc: bad@evil.test')
        ->and($mail->messages[0]['html'])->not->toContain('evil.example')
        ->and($mail->messages[0]['html'])->not->toContain('<script>');
});

test('a quote request ignores a filled honeypot and a rushed submission', function () {
    $mail = fakeMicrosoftGraphMail();
    config(['contact.recipient' => 'leads@gatewaydoors.test']);

    $this
        ->post(route('contact.store'), [
            'name' => 'Bot',
            'email' => 'bot@example.com',
            'message' => 'Buy doors now.',
            'website' => 'https://spam.example',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect()
        ->assertSessionHas('contact.success', true);

    expect(ContactSubmission::query()->count())->toBe(0)
        ->and($mail->messages)->toBeEmpty();

    $this
        ->post(route('contact.store'), [
            'name' => 'Rushed Person',
            'email' => 'rushed@example.com',
            'message' => 'Need a door.',
            'website' => '',
            'human_check' => '1',
            'contact_guard' => \Illuminate\Support\Facades\Crypt::encryptString((string) now()->getTimestamp()),
        ])
        ->assertSessionHasErrors('contact_guard');

    expect(ContactSubmission::query()->count())->toBe(0);
});
