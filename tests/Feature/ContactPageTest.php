<?php

use App\Models\ContactSubmission;
use App\Services\MicrosoftGraphMailService;
use App\Support\ContactRobotCheck;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;

function fakeContactPageMail(): MicrosoftGraphMailService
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

test('the public contact page is available to guests', function () {
    $this->get('/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Contact')
            ->where('inquiryType', null)
        );
});

test('the registration request page opens the contact form for portal access', function () {
    $this->get('/register-request')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Contact')
            ->where('inquiryType', 'Registration / Portal Access')
        );
});

test('a public contact request is emailed to sales with the inquiry type and reply-to', function () {
    $mail = fakeContactPageMail();

    $this
        ->from('/contact')
        ->post(route('contact.store'), [
            'name' => 'Jordan Hale',
            'email' => 'jordan@example.com',
            'phone_number' => '555-0100',
            'organization' => 'Hale Builders',
            'inquiry_type' => 'Registration / Portal Access',
            'message' => 'Please review portal access for our project team.',
            'source_url' => url('/contact'),
            'website' => '',
            'contact_guard' => Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect('/contact')
        ->assertSessionHas('contact.success', true);

    $submission = ContactSubmission::query()
        ->where('email', 'jordan@example.com')
        ->firstOrFail();

    expect($submission->name)->toBe('Jordan Hale')
        ->and($submission->organization)->toBe('Hale Builders')
        ->and($submission->project_type)->toBe('Registration / Portal Access')
        ->and($mail->messages)->toHaveCount(1)
        ->and($mail->messages[0]['to'])->toBe('sales@gateway-ds.com')
        ->and($mail->messages[0]['replyTo'])->toBe('jordan@example.com')
        ->and($mail->messages[0]['subject'])->toBe(
            'Gateway Door Systems: Registration / Portal Access from Jordan Hale',
        )
        ->and($mail->messages[0]['html'])->toContain('Registration / Portal Access')
        ->and($mail->messages[0]['html'])->toContain('Please review portal access for our project team.');
});

test('a public contact request rejects a missing name and an invalid email', function () {
    fakeContactPageMail();

    $this
        ->from('/contact')
        ->post(route('contact.store'), [
            'name' => '',
            'email' => 'not-an-email',
            'inquiry_type' => 'General Inquiry',
            'message' => 'Please contact me.',
            'source_url' => url('/contact'),
            'website' => '',
            'contact_guard' => Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect('/contact')
        ->assertSessionHasErrors(['name', 'email']);

    expect(ContactSubmission::query()->count())->toBe(0);
});

test('a public contact request requires an inquiry type', function () {
    fakeContactPageMail();

    $this
        ->from('/contact')
        ->post(route('contact.store'), [
            'name' => 'Alex Rivera',
            'email' => 'alex@example.com',
            'message' => 'Please contact me.',
            'source_url' => url('/contact'),
            'website' => '',
            'contact_guard' => Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect('/contact')
        ->assertSessionHasErrors('inquiry_type');

    expect(ContactSubmission::query()->count())->toBe(0);
});

test('the public contact page includes the site robot check', function () {
    config(['services.robot_challenge' => true]);

    $this->get('/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Contact')
            ->where('robotChallenge.prompt', fn ($prompt) => is_string($prompt) && str_starts_with($prompt, 'Click every '))
            ->has('robotChallenge.tiles', 16)
        );
});

test('the contact robot check stays the same when the page reloads', function () {
    config(['services.robot_challenge' => true]);

    $this->get('/contact')->assertOk();

    $first = session(ContactRobotCheck::SESSION_KEY);

    $this->get('/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('robotChallenge.token', $first['token'])
            ->where('robotChallenge.prompt', $first['prompt'])
        );

    $this->get('/register-request')->assertOk();

    expect(session(ContactRobotCheck::SESSION_KEY)['token'])->toBe($first['token']);
});

test('a public contact request requires the site robot check', function () {
    fakeContactPageMail();
    config(['services.robot_challenge' => true]);

    $this->get('/contact')->assertOk();

    $this
        ->from('/contact')
        ->post(route('contact.store'), [
            'name' => 'Jordan Hale',
            'email' => 'jordan@example.com',
            'inquiry_type' => 'General Inquiry',
            'message' => 'Please contact me.',
            'source_url' => url('/contact'),
            'website' => '',
            'contact_guard' => Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect('/contact')
        ->assertSessionHasErrors('captcha');

    expect(ContactSubmission::query()->count())->toBe(0)
        ->and(session(ContactRobotCheck::SESSION_KEY)['token'] ?? null)->not->toBeNull();

    $token = session(ContactRobotCheck::SESSION_KEY)['token'];

    $this->get('/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('robotChallenge.token', $token)
        );
});

test('a public contact request accepts a completed click robot check', function () {
    $mail = fakeContactPageMail();
    config(['services.robot_challenge' => true]);

    $this->get('/contact')->assertOk();

    $challenge = session(ContactRobotCheck::SESSION_KEY);
    $payload = json_decode(Crypt::decryptString($challenge['token']), true);

    $this->travel(4)->seconds();

    $this
        ->from('/contact')
        ->post(route('contact.store'), [
            'name' => 'Jordan Hale',
            'email' => 'jordan.robot@example.com',
            'inquiry_type' => 'General Inquiry',
            'message' => 'Please contact me about a project.',
            'source_url' => url('/contact'),
            'website' => '',
            'contact_guard' => Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
            'challenge_token' => $challenge['token'],
            'challenge_answer' => implode(',', $payload['answers']),
        ])
        ->assertRedirect('/contact')
        ->assertSessionHas('contact.success', true);

    expect(ContactSubmission::query()->where('email', 'jordan.robot@example.com')->exists())->toBeTrue()
        ->and($mail->messages)->toHaveCount(1)
        ->and($mail->messages[0]['to'])->toBe('sales@gateway-ds.com');
});

test('a public contact request rejects an unknown inquiry type', function () {
    fakeContactPageMail();

    $this
        ->from('/contact')
        ->post(route('contact.store'), [
            'name' => 'Alex Rivera',
            'email' => 'alex@example.com',
            'inquiry_type' => 'Admin password reset',
            'message' => 'Please contact me.',
            'source_url' => url('/contact'),
            'website' => '',
            'contact_guard' => Crypt::encryptString((string) now()->subSeconds(5)->getTimestamp()),
        ])
        ->assertRedirect('/contact')
        ->assertSessionHasErrors('inquiry_type');

    expect(ContactSubmission::query()->count())->toBe(0);
});
