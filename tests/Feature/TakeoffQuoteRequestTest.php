<?php

use App\Models\ContactDirectory\ContactActivity;
use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\Project;
use App\Models\Takeoff;
use App\Models\TakeoffSupplierRequest;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\MicrosoftGraphMailService;

function quoteRequestTakeoff(User $user): Takeoff
{
    $project = Project::create([
        'name' => 'Shielded lab',
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);

    return Takeoff::create([
        'project_id' => $project->id,
        'title' => 'Door takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
        'markup_rate' => '0.000000',
        'created_by' => $user->id,
    ]);
}

function quoteRequestUser(string $level = UserLevel::ADMINISTRATOR): User
{
    $record = UserLevel::firstOrCreate(['name' => $level]);

    return User::factory()->create([
        'level_id' => $record->id,
        'name' => 'Ricardo Scarpim',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);
}

function quoteRequestSupplier(User $owner, string $name = 'Krieger', string $email = 'quotes@krieger.example'): ContactDirectoryContact
{
    $contact = ContactDirectoryContact::create([
        'first_name' => 'Melissa',
        'last_name' => 'Krieger',
        'supplier_name' => $name,
        'contact_type' => 'supplier',
        'owner_id' => $owner->id,
    ]);

    $contact->emailAddresses()->create([
        'email_address' => $email,
        'label' => 'main',
        'is_primary' => true,
    ]);

    return $contact;
}

test('a takeoff quote request lists suppliers and the openings', function () {
    $user = quoteRequestUser();
    $takeoff = quoteRequestTakeoff($user);
    $takeoff->openings()->create([
        'tag' => 'D1',
        'opening_type' => 'door',
        'quantity' => '2.00',
        'width' => '36.000',
        'height' => '84.000',
        'dimension_unit' => 'in',
        'location' => 'Lobby',
        'scope' => 'both',
    ]);
    $takeoff->openings()->create([
        'tag' => 'W9',
        'opening_type' => 'window',
        'quantity' => '1.00',
        'dimension_unit' => 'in',
        'scope' => 'supply',
        'disposition' => 'excluded',
    ]);
    quoteRequestSupplier($user);

    $this->actingAs($user)
        ->getJson(route('admin.takeoffs.quote-request.show', $takeoff))
        ->assertOk()
        ->assertJsonPath('suppliers.0.name', 'Krieger')
        ->assertJsonPath('suppliers.0.email', 'quotes@krieger.example')
        ->assertJsonPath('can_send', true)
        ->assertJsonFragment(['subject' => 'Quote request for '.$takeoff->project->project_number.' — Shielded lab'])
        ->assertSee('D1')
        ->assertDontSee('W9');
});

test('sending a quote request uses the edited text and records the supplier', function () {
    $user = quoteRequestUser();
    $takeoff = quoteRequestTakeoff($user);
    $takeoff->openings()->create([
        'tag' => 'D1',
        'opening_type' => 'door',
        'quantity' => '2.00',
        'dimension_unit' => 'in',
        'scope' => 'both',
    ]);
    $supplier = quoteRequestSupplier($user);
    $sent = new stdClass;
    $sent->messages = [];
    app()->instance(MicrosoftGraphMailService::class, new class($sent) extends MicrosoftGraphMailService
    {
        public function __construct(private stdClass $sent) {}

        public function sendComposed(
            string $mailbox,
            array $to,
            string $subject,
            string $content,
            string $contentType = 'Text',
            array $cc = [],
            array $bcc = [],
            string $importance = 'normal',
            array $attachments = [],
        ): void {
            $this->sent->messages[] = compact('to', 'subject', 'content');
        }
    });

    $this->actingAs($user)
        ->post(route('admin.takeoffs.quote-request.store', $takeoff), [
            'contact_id' => $supplier->id,
            'subject' => 'Pricing for the lab',
            'body' => '<p>Hello Melissa,</p><p>Please use the revised schedule.</p><p>Opening D1 is included.</p>',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $request = TakeoffSupplierRequest::query()->first();

    expect($sent->messages)->toHaveCount(1)
        ->and($sent->messages[0]['to'])->toBe(['quotes@krieger.example'])
        ->and($sent->messages[0]['subject'])->toBe('Pricing for the lab')
        ->and($sent->messages[0]['content'])->toContain('Please use the revised schedule.')
        ->and($sent->messages[0]['content'])->toContain('Opening D1 is included.')
        ->and($request->contact_id)->toBe($supplier->id)
        ->and($request->mail_delivered)->toBeTrue()
        ->and($request->subject)->toBe('Pricing for the lab');

    expect(ContactActivity::query()->where('contact_id', $supplier->id)->value('mail_delivered'))->toBeTrue();
    expect($takeoff->audits()->where('action', 'quote_request.sent')->exists())->toBeTrue();
});

test('a quote request stays with suppliers who have an email', function () {
    $user = quoteRequestUser();
    $takeoff = quoteRequestTakeoff($user);
    $customer = ContactDirectoryContact::create([
        'first_name' => 'Brian',
        'supplier_name' => 'Krieger',
        'contact_type' => 'customer',
        'owner_id' => $user->id,
    ]);
    $customer->emailAddresses()->create([
        'email_address' => 'brian@example.com',
        'label' => 'main',
        'is_primary' => true,
    ]);

    $this->actingAs($user)
        ->getJson(route('admin.takeoffs.quote-request.show', $takeoff))
        ->assertOk()
        ->assertJsonCount(0, 'suppliers');

    $this->actingAs($user)
        ->post(route('admin.takeoffs.quote-request.store', $takeoff), [
            'contact_id' => $customer->id,
            'subject' => 'Pricing',
            'body' => '<p>Hello</p>',
        ])
        ->assertSessionHasErrors('contact_id');
});

test('an account without the contact directory cannot request a supplier quote', function () {
    $user = quoteRequestUser(UserLevel::ADMIN);
    $takeoff = quoteRequestTakeoff($user);

    $this->actingAs($user)
        ->getJson(route('admin.takeoffs.quote-request.show', $takeoff))
        ->assertForbidden();
});
