<?php

use App\Models\Bid;
use App\Models\JobBidVersion;
use App\Models\JobLostBid;
use App\Models\JobOnHoldBid;
use App\Models\Project;
use App\Models\ProjectControl;
use App\Models\ProjectControlOpening;
use App\Models\ProjectControlTerm;
use App\Models\ProjectStatus;
use App\Models\Quotation;
use App\Models\Takeoff;
use App\Models\TakeoffOpening;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\MicrosoftGraphMailService;
use App\Support\ProjectControlSnapshot;
use App\Support\SimpleXlsx;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

function controlAdmin(): User
{
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);

    return User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
    ]);
}

function controlWorkbook(): UploadedFile
{
    $followUp = now()->format('m/d/Y');
    $path = tempnam(sys_get_temp_dir(), 'gds-control-').'.xlsx';
    SimpleXlsx::save([
        'Jobs & Bids' => [
            ['Current Jobs & Bid Pipeline'],
            ['Job ID', 'Project / Job', 'Customer / Prime', 'Status', 'Current Value', 'Customer Deposit %', 'Bid / Quote Date', 'Next Follow-Up Date', 'Est Material / Supplier Cost', 'Counts in $1,927,725 Demonstrated Value?', 'Next Procurement / Sales Step', 'Probability'],
            ['J-010', 'Barn restoration', 'Brian Gallagher', 'Quote sent', 1000, 50, 46247, $followUp, 400, 'Yes', 'Call Brian about the pair', '0.6'],
            ['J-011', 'Albany office', 'Stantec', 'CLOSED / LOST 10/13/2026', 500, null, null, null, null, 'No', 'No further pursuit', null],
            ['J-012', 'Ebtech acoustic', 'Joseph Pavlic', 'ON HOLD / INACTIVE', 200, null, null, null, null, 'Yes', 'Wait for a new site', null],
            ['J-013', 'Parker-Lord Seagertown package', 'Perry Construction', 'Drawing review', 1832340, null, null, null, null, 'No', 'Await the latest drawings', null],
        ],
        'Bid Versions' => [
            ['Job ID', 'Project', 'Bid / Quote Version', 'Date', 'Amount', 'Current?', 'Double-Count Rule', 'Document', 'Notes'],
            ['J-010', 'Barn restoration', 'Paired opening', '10/07/2026', 1000, 'Yes', 'Count at project level only', 'barn.pdf', 'Current customer quote'],
            ['J-010', 'Barn restoration', 'Earlier package', '09/01/2026', 5000, 'Subset / alternate', 'DO NOT ADD to the current quote', 'draft.pdf', 'Superseded scope'],
        ],
        'Door & Material Inventory' => [
            ['Job ID', 'Project', 'Category', 'Item / Door Description', 'Mark / Building', 'Size', 'Qty', 'Unit', 'Fire / Acoustic / Blast Requirement', 'Included Hardware / Accessories', 'Additional Inventory Needed', 'Procurement Status', 'Quoted Unit Sell', 'Extended Sell', 'Supplier / Basis', 'Notes'],
            ['J-010', 'Barn restoration', 'Acoustic Door', 'STC-40 pair', '18A', '36 x 80', 1, 'assembly', 'STC-40', 'Seals', 'Fasteners', 'Quote on file – PO not verified', 17250, 17250, 'Krieger', 'Supply only'],
            ['J-011', 'Albany office', 'Acoustic Door', 'STC-50 door', '1', '36 x 84', 3, 'assembly', 'STC-50', null, null, 'Quote on file – PO not verified', null, null, 'Krieger', null],
        ],
        'Procurement Tracker' => [
            ['Job ID', 'Project', 'Door / Assembly', 'Qty', 'Manufacturer / Vendor', 'Quote / Bid #', 'Manufacturer Quote Date', 'Customer Quote / Bid Value', 'Supplier Quote / Cost Basis', 'Order Status', 'PO #', 'Expected Lead Time', 'Evidence / Next Action'],
            ['J-010', 'Barn restoration', 'STC-40 pair', 1, 'Krieger', '8.420.26', '10/05/2026', 1000, 600, 'Not ordered', null, '13 weeks', 'Wait for the selected configuration'],
            ['J-010', 'Barn restoration', 'Hardware set', 1, 'Allegion', '9.100.26', null, null, 80, 'Ordered', 'PO-9', '2 weeks', 'PO issued'],
        ],
        'Parker-Lord Blast Detail' => [
            ['Building', 'Door Size / Description', 'Qty', 'Door Material Unit Price', 'Allocated Install/Freight/Handling Per Door', 'Combined Installed Unit Price', 'Building Total', 'Notes'],
            ['Building 19', '8 x 8 Blast Door w/ Vision Glazing', 1, 49500, 17187.5, 66687.5, 66687.5, 'Factory vision glazing'],
            ['Total Preliminary Blast Door Bid', null, null, null, null, null, 634000, null],
        ],
    ], $path);

    return new UploadedFile($path, 'tracker.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

test('guests and regular users cannot open project control', function () {
    $this->get(route('admin.project-control.index'))->assertRedirect(route('login'));

    $regular = User::factory()->create();

    $this->actingAs($regular)
        ->get(route('admin.project-control.index'))
        ->assertForbidden();

    $this->actingAs($regular)
        ->post(route('admin.project-control.import'), ['workbook' => controlWorkbook()])
        ->assertForbidden();
});

test('a super administrator imports the tracker and the reports stay in step', function () {
    $admin = controlAdmin();
    $workbook = controlWorkbook();

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => $workbook])
        ->assertRedirect()
        ->assertSessionHas('success');

    $barn = ProjectControl::query()->where('job_code', 'J-010')->first();

    expect($barn)->not->toBeNull()
        ->and($barn->pipeline_status)->toBe('active')
        ->and($barn->bid_date->toDateString())->toBe('2026-08-13')
        ->and($barn->probability)->toBe('60%')
        ->and($barn->counts_in_demonstrated)->toBeTrue()
        ->and($barn->current_value)->toBe('1000.00')
        ->and($barn->bids)->toHaveCount(2)
        ->and($barn->bids[1]->standing)->toBe('subset')
        ->and($barn->openings)->toHaveCount(1)
        ->and($barn->procurements)->toHaveCount(2)
        ->and(ProjectControl::query()->where('name', 'like', '%Parker-Lord%')->first()->openings)->toHaveCount(1)
        ->and(ProjectControl::query()->where('job_code', 'J-011')->value('pipeline_status'))->toBe('lost')
        ->and(ProjectControl::query()->where('job_code', 'J-012')->value('pipeline_status'))->toBe('on_hold');

    $this->actingAs($admin)
        ->get(route('admin.project-control.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/ProjectControl/Index')
            ->where('report', 'pipeline')
            ->where('summary.pipeline_value', '1833340.00')
            ->where('summary.demonstrated_value', '1200.00')
            ->where('summary.known_margin', '60.00')
            ->where('summary.deposits_due', '500.00')
            ->where('summary.unordered_openings', 2)
            ->where('summary.calls_this_week', 1)
            ->where('summary.active_count', 2)
            ->where('summary.hold_count', 1)
            ->where('summary.lost_count', 1)
            ->where('jobs', fn ($jobs) => collect($jobs)->pluck('job_code')->all() === ['J-010', 'J-013'])
        );

    $this->actingAs($admin)
        ->get(route('admin.project-control.index', ['report' => 'queue']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('calls.0.customer', 'Brian Gallagher')
            ->where('calls.0.job_code', 'J-010')
        );

    $this->actingAs($admin)
        ->patch(route('admin.project-control.update', $barn), [
            'job_code' => 'J-010',
            'name' => 'Barn restoration',
            'customer' => 'Brian Gallagher',
            'pipeline_status' => 'active',
            'current_value' => '2500',
            'material_cost' => '400',
            'deposit_percent' => '50',
            'next_follow_up_date' => now()->toDateString(),
            'next_step' => 'Call Brian about the revised pair',
            'counts_in_demonstrated' => true,
            'bids' => [[
                'name' => 'Paired opening',
                'quoted_on' => '2026-10-07',
                'amount' => '2500',
                'standing' => 'current',
                'count_rule' => 'Count at project level only',
                'document' => 'barn.pdf',
                'notes' => '',
            ]],
            'openings' => [[
                'description' => 'STC-40 pair',
                'procurement_status' => 'Quote on file – PO not verified',
                'quantity' => '1',
            ]],
            'procurements' => [],
        ])
        ->assertRedirect(route('admin.project-control.edit', $barn));

    expect($barn->fresh()->current_value)->toBe('2500.00')
        ->and($barn->fresh()->bids)->toHaveCount(1)
        ->and($barn->fresh()->procurements)->toHaveCount(0);

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => controlWorkbook()])
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'job updated'));

    expect(ProjectControl::query()->count())->toBe(4)
        ->and(ProjectControl::query()->where('job_code', 'J-010')->value('current_value'))->toBe('1000.00')
        ->and($barn->fresh()->bids)->toHaveCount(2)
        ->and($barn->fresh()->bids->firstWhere('name', 'Paired opening')?->amount)->toBe('1000.00')
        ->and($barn->fresh()->openings)->toHaveCount(1)
        ->and($barn->fresh()->procurements)->toHaveCount(2);

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => controlWorkbook()])
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'jobs unchanged'));

    expect(ProjectControl::query()->count())->toBe(4)
        ->and($barn->fresh()->bids)->toHaveCount(2)
        ->and($barn->fresh()->openings)->toHaveCount(1)
        ->and($barn->fresh()->procurements)->toHaveCount(2);

    $export = $this->actingAs($admin)
        ->get(route('admin.project-control.export'));

    $export->assertOk();
    $saved = tempnam(sys_get_temp_dir(), 'gds-export-');
    file_put_contents($saved, $export->streamedContent());
    $sheets = SimpleXlsx::read($saved);
    $flat = collect($sheets['Pipeline'] ?? [])->flatten()->implode(' ');

    expect($flat)->toContain('Barn restoration')
        ->and($flat)->not->toContain('Albany office');

    @unlink($saved);
});

test('a workbook stored with shared strings imports the job and the excel date', function () {
    $path = tempnam(sys_get_temp_dir(), 'gds-shared-').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Jobs &amp; Bids" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Job ID</t></si><si><t>Project / Job</t></si><si><t>Status</t></si><si><t>J-020</t></si><si><t>Shared string job</t></si><si><t>Quote sent</t></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="inlineStr"><is><t>Current Value</t></is></c><c r="E1" t="inlineStr"><is><t>Bid / Quote Date</t></is></c></row><row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="C2" t="s"><v>5</v></c><c r="D2"><v>80</v></c><c r="E2"><v>46247</v></c></row></sheetData></worksheet>');
    $zip->close();

    $this->actingAs(controlAdmin())
        ->post(route('admin.project-control.import'), [
            'workbook' => new UploadedFile($path, 'shared.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $job = ProjectControl::query()->where('job_code', 'J-020')->first();

    expect($job)->not->toBeNull()
        ->and($job->name)->toBe('Shared string job')
        ->and($job->current_value)->toBe('80.00')
        ->and($job->bid_date->toDateString())->toBe('2026-08-13');

    @unlink($path);
});

test('project control import ignores duplicate jobs and related spreadsheet rows', function () {
    $path = tempnam(sys_get_temp_dir(), 'gds-control-').'.xlsx';
    SimpleXlsx::save([
        'Jobs & Bids' => [
            ['Job ID', 'Project / Job', 'Status', 'Current Value'],
            ['J-030', 'Duplicate-safe job', 'Quote sent', 900],
            ['J-030', 'Duplicate-safe job', 'Quote sent', 900],
        ],
        'Bid Versions' => [
            ['Job ID', 'Bid / Quote Version', 'Date', 'Amount', 'Current?'],
            ['J-030', 'Base bid', '11/12/2026', 900, 'Yes'],
            ['J-030', 'Base bid', '11/12/2026', 900, 'Yes'],
        ],
    ], $path);

    $this->actingAs(controlAdmin())
        ->post(route('admin.project-control.import'), [
            'workbook' => new UploadedFile($path, 'duplicates.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, '2 duplicate spreadsheet rows ignored'));

    $control = ProjectControl::query()->where('job_code', 'J-030')->first();

    expect(ProjectControl::query()->where('job_code', 'J-030')->count())->toBe(1)
        ->and($control)->not->toBeNull()
        ->and($control->bids)->toHaveCount(1);

    @unlink($path);
});

test('a partial workbook updates supplied columns without clearing other project control data', function () {
    $admin = controlAdmin();
    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => controlWorkbook()])
        ->assertRedirect();

    $control = ProjectControl::query()->where('job_code', 'J-010')->firstOrFail();
    $bid = $control->bids()->where('name', 'Paired opening')->firstOrFail();
    $bid->update(['notes' => 'Keep this internal note']);
    $control->bids()->create([
        'sort_order' => 99,
        'name' => 'Manual internal option',
        'amount' => 75,
        'standing' => 'historical',
    ]);

    $path = tempnam(sys_get_temp_dir(), 'gds-control-').'.xlsx';
    SimpleXlsx::save([
        'Jobs & Bids' => [
            ['Job ID', 'Project / Job', 'Current Value'],
            ['J-010', 'Barn restoration revised', 1250],
        ],
        'Bid Versions' => [
            ['Job ID', 'Bid / Quote Version', 'Amount'],
            ['J-010', 'Paired opening', 1250],
        ],
    ], $path);

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), [
            'workbook' => new UploadedFile($path, 'partial.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])
        ->assertRedirect();

    expect($control->fresh()->name)->toBe('Barn restoration revised')
        ->and($control->fresh()->current_value)->toBe('1250.00')
        ->and($control->fresh()->customer)->toBe('Brian Gallagher')
        ->and($bid->fresh()->amount)->toBe('1250.00')
        ->and($bid->fresh()->notes)->toBe('Keep this internal note')
        ->and($control->bids()->where('name', 'Manual internal option')->exists())->toBeTrue();

    @unlink($path);
});

test('project control search uses the follow-up start and end dates', function () {
    $admin = controlAdmin();

    ProjectControl::query()->create([
        'job_code' => 'J-201',
        'name' => 'October barn',
        'pipeline_status' => 'active',
        'next_follow_up_date' => '2026-10-12',
        'current_value' => 10,
    ]);
    ProjectControl::query()->create([
        'job_code' => 'J-202',
        'name' => 'November plant',
        'pipeline_status' => 'active',
        'next_follow_up_date' => '2026-11-20',
        'current_value' => 20,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.project-control.index', [
            'start' => '2026-10-01',
            'end' => '2026-10-31',
            'search' => 'barn',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.start', '2026-10-01')
            ->where('filters.end', '2026-10-31')
            ->where('jobs', fn ($jobs) => collect($jobs)->pluck('job_code')->all() === ['J-201'])
        );
});

test('a follow-up reminder can use a popup and the person microsoft 365 mailbox', function () {
    $admin = controlAdmin();
    $admin->forceFill([
        'email' => 'personal@example.com',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ])->save();
    $job = ProjectControl::query()->create([
        'job_code' => 'J-301',
        'name' => 'Reminder barn',
        'customer' => 'Brian Gallagher',
        'pipeline_status' => 'active',
        'next_step' => 'Call Brian',
    ]);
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
            $this->sent->messages[] = compact('mailbox', 'to', 'subject', 'content');
        }
    });

    $this->actingAs($admin)
        ->post(route('admin.project-control.reminders.store'), [
            'project_control_id' => $job->uuid,
            'remind_at' => now()->subMinute()->toISOString(),
            'note' => 'Ask about the pair.',
            'user_ids' => [$admin->id],
            'notify_popup' => true,
            'notify_email' => true,
            'reminder_email' => 'outside@example.com',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->getJson(route('admin.project-control.reminders.due'))
        ->assertOk()
        ->assertJsonPath('reminders.0.job_code', 'J-301')
        ->assertJsonPath('reminders.0.note', 'Ask about the pair.');

    expect($sent->messages)->toHaveCount(1)
        ->and($sent->messages[0]['mailbox'])->toBe('ricardo@gateway-ds.com')
        ->and($sent->messages[0]['to'])->toBe(['outside@example.com'])
        ->and($sent->messages[0]['content'])->toContain('width="72"')
        ->and($sent->messages[0]['content'])->toContain('Reminder barn')
        ->and($sent->messages[0]['content'])->not->toContain('cid:');

    $reminder = $job->fresh()->reminders()->first();

    $this->actingAs($admin)
        ->postJson(route('admin.project-control.reminders.dismiss', $reminder))
        ->assertOk();

    $this->actingAs($admin)
        ->getJson(route('admin.project-control.reminders.due'))
        ->assertOk()
        ->assertJsonCount(0, 'reminders');

    $admin->forceFill(['microsoft_mailbox' => null])->save();

    $this->actingAs($admin)
        ->post(route('admin.project-control.reminders.store'), [
            'project_control_id' => $job->uuid,
            'remind_at' => now()->addHour()->toISOString(),
            'user_ids' => [$admin->id],
            'notify_popup' => false,
            'notify_email' => true,
            'reminder_email' => 'someone@example.com',
        ])
        ->assertSessionHasErrors('reminder_email');
});

it('saves more than one follow-up reminder on the same job', function () {
    $admin = controlAdmin();
    $job = ProjectControl::query()->create([
        'job_code' => 'J-302',
        'name' => 'Two reminders',
        'pipeline_status' => 'active',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.project-control.reminders.store'), [
            'project_control_id' => $job->uuid,
            'remind_at' => now()->addDay()->toISOString(),
            'note' => 'First call',
            'user_ids' => [$admin->id],
            'notify_popup' => true,
            'notify_email' => false,
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Reminder saved.');

    $this->actingAs($admin)
        ->post(route('admin.project-control.reminders.store'), [
            'project_control_id' => $job->uuid,
            'remind_at' => now()->addDays(2)->toISOString(),
            'note' => 'Second call',
            'user_ids' => [$admin->id],
            'notify_popup' => true,
            'notify_email' => false,
        ])
        ->assertRedirect();

    $notes = $job->fresh()->reminders->pluck('note')->all();

    expect($notes)->toContain('First call')
        ->and($notes)->toContain('Second call');
});

it('saves several follow-up reminders when a job is created', function () {
    $admin = controlAdmin();

    $this->actingAs($admin)
        ->post(route('admin.project-control.store'), [
            'job_code' => 'J-303',
            'name' => 'Queued reminders',
            'pipeline_status' => 'active',
            'counts_in_demonstrated' => false,
            'bids' => [],
            'openings' => [],
            'procurements' => [],
            'reminders' => [
                [
                    'remind_at' => now()->addDay()->toISOString(),
                    'note' => 'Morning call',
                    'user_ids' => [$admin->id],
                    'notify_popup' => true,
                    'notify_email' => false,
                ],
                [
                    'remind_at' => now()->addDays(3)->toISOString(),
                    'note' => 'Afternoon call',
                    'user_ids' => [$admin->id],
                    'notify_popup' => true,
                    'notify_email' => false,
                ],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $job = ProjectControl::query()->where('job_code', 'J-303')->first();
    $notes = $job?->reminders->pluck('note')->all() ?? [];

    expect($notes)->toContain('Morning call')
        ->and($notes)->toContain('Afternoon call');
});

it('links an opening to a takeoff and saves a reminder with the job', function () {
    $admin = controlAdmin();
    $job = ProjectControl::query()->create([
        'job_code' => 'J-410',
        'name' => 'Takeoff barn',
        'customer' => 'Brian Gallagher',
        'location' => '12 Main',
        'pipeline_status' => 'active',
        'current_value' => '1800',
        'scope_summary' => '<p>Acoustic pair</p>',
        'next_step' => '<p>Call Brian</p>',
    ]);
    $opening = $job->openings()->create([
        'sort_order' => 1,
        'category' => 'Acoustic Window',
        'description' => 'STC window',
        'mark' => 'W1',
        'size' => '36 x 48',
        'quantity' => 2,
        'requirement' => 'STC 45',
        'hardware' => 'Closer',
        'notes' => 'North wall',
    ]);

    $first = $this->actingAs($admin)
        ->get(route('admin.project-control.openings.takeoff', [$job, $opening]));

    $job->refresh();
    $opening->refresh();
    $takeoff = Takeoff::query()->first();
    $takeoffOpening = $takeoff?->openings()->first();

    $first->assertRedirect(route('admin.takeoffs.show', $takeoff));

    expect($job->project?->name)->toBe('Takeoff barn')
        ->and(Takeoff::query()->count())->toBe(1)
        ->and($opening->takeoff_opening_id)->toBe($takeoffOpening?->id)
        ->and($takeoffOpening?->opening_type)->toBe('window')
        ->and((float) $takeoffOpening?->width)->toBe(36.0)
        ->and((float) $takeoffOpening?->height)->toBe(48.0)
        ->and((float) $takeoffOpening?->quantity)->toBe(2.0)
        ->and($takeoffOpening?->notes)->toContain('STC window')
        ->and($takeoffOpening?->notes)->toContain('North wall');

    $this->actingAs($admin)
        ->get(route('admin.project-control.openings.takeoff', [$job, $opening]))
        ->assertRedirect(route('admin.takeoffs.show', $takeoff));

    expect(Takeoff::query()->count())->toBe(1)
        ->and(TakeoffOpening::query()->count())->toBe(1)
        ->and(Project::query()->count())->toBe(1);

    $this->actingAs($admin)
        ->patch(route('admin.project-control.update', $job), [
            'job_code' => 'J-410',
            'name' => 'Takeoff barn',
            'pipeline_status' => 'active',
            'next_step' => '<p>Call Brian tomorrow</p>',
            'counts_in_demonstrated' => false,
            'openings' => [[
                'id' => $opening->id,
                'description' => 'STC window revised',
                'mark' => 'W1',
            ]],
            'bids' => [],
            'procurements' => [],
            'remind_at' => now()->addDay()->toISOString(),
            'reminder_note' => 'Follow the window',
            'reminder_user_ids' => [$admin->id],
            'notify_popup' => true,
            'notify_email' => false,
        ])
        ->assertRedirect(route('admin.project-control.edit', $job));

    expect($opening->fresh()->description)->toBe('STC window revised')
        ->and($opening->fresh()->takeoff_opening_id)->toBe($takeoffOpening?->id)
        ->and($job->fresh()->reminders)->toHaveCount(1)
        ->and($job->fresh()->next_step)->toBe('<p>Call Brian tomorrow</p>');

    $this->actingAs($admin)
        ->get(route('admin.project-control.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('jobs.0.next_step', 'Call Brian tomorrow')
        );
});

it('brings every takeoff opening onto the job and keeps the link', function () {
    $admin = controlAdmin();
    $project = Project::query()->create(['name' => 'Linked barn']);
    $job = ProjectControl::query()->create([
        'job_code' => 'J-882',
        'name' => 'Linked barn',
        'pipeline_status' => 'active',
        'project_id' => $project->id,
    ]);
    $matched = $job->openings()->create([
        'sort_order' => 1,
        'description' => 'Existing pair',
        'mark' => 'A1',
        'quantity' => 1,
    ]);
    $job->openings()->create([
        'sort_order' => 2,
        'description' => 'Job only leaf',
        'mark' => 'B1',
        'quantity' => 1,
    ]);
    $takeoff = Takeoff::query()->create([
        'project_id' => $project->id,
        'title' => 'Linked takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
    ]);
    $takeoffMatch = $takeoff->openings()->create([
        'opening_type' => 'door',
        'tag' => 'A1',
        'quantity' => 2,
        'width' => 36,
        'height' => 84,
        'product_category' => 'Acoustic Door',
        'notes' => 'Existing pair from drawings',
        'sort_order' => 1,
    ]);
    $takeoff->openings()->create([
        'opening_type' => 'window',
        'tag' => 'W2',
        'quantity' => 3,
        'width' => 48,
        'height' => 60,
        'product_category' => 'Acoustic Window',
        'notes' => 'North window',
        'sort_order' => 2,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.project-control.edit', $job))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('control.openings', function ($openings) use ($matched, $takeoffMatch) {
            $rows = collect($openings);
            $kept = $rows->firstWhere('mark', 'A1');
            $brought = $rows->firstWhere('mark', 'W2');

            return $rows->count() === 3
                && $kept['id'] === $matched->id
                && $kept['description'] === 'Existing pair'
                && $brought['description'] === 'Acoustic Window'
                && $brought['notes'] === 'North window'
                && $brought['size'] === '48 x 60 in'
                && $brought['category'] === 'Acoustic Window'
                && $matched->fresh()->takeoff_opening_id === $takeoffMatch->id;
        }));

    expect($job->openings()->count())->toBe(3)
        ->and($takeoff->openings()->count())->toBe(3)
        ->and($job->openings()->where('mark', 'B1')->value('takeoff_opening_id'))->not->toBeNull()
        ->and($job->openings()->where('mark', 'W2')->value('takeoff_opening_id'))->not->toBeNull();

    $this->actingAs($admin)
        ->get(route('admin.project-control.edit', $job))
        ->assertOk();

    expect($job->openings()->count())->toBe(3)
        ->and($takeoff->openings()->count())->toBe(3);
});

it('links the longacre job to the longacre takeoff and copies its openings', function () {
    $admin = controlAdmin();
    $project = Project::query()->create([
        'name' => 'Longacre',
        'project_number' => 'GDS-2026-0001',
    ]);
    $duplicate = Project::query()->create([
        'name' => 'Longacre / Open Jar Studios – GDS-10.430.26',
    ]);
    $job = ProjectControl::query()->create([
        'job_code' => 'J-014',
        'name' => 'Longacre / Open Jar Studios – GDS-10.430.26',
        'pipeline_status' => 'active',
        'project_id' => $duplicate->id,
        'bid_document' => 'GDS_Open_Jar_Studios_Installed_Bid_GDS-10.430.26.pdf',
    ]);
    $takeoff = Takeoff::query()->create([
        'project_id' => $project->id,
        'title' => 'GDS-2026-0001 Longacre — A-600.00',
        'status' => 'draft',
        'pricing_method' => 'markup',
    ]);
    $takeoff->openings()->create([
        'opening_type' => 'door',
        'tag' => '101',
        'location' => 'Lobby',
        'quantity' => 1,
        'width' => 36,
        'height' => 84,
        'product_category' => 'Acoustic Door',
        'manufacturer' => 'Krieger',
        'hardware_set' => 'Set A',
        'acoustic_requirement' => 'STC 53',
        'fire_requirement' => '45 min',
        'notes' => 'Single leaf',
        'sort_order' => 1,
    ]);
    $takeoff->openings()->create([
        'opening_type' => 'door',
        'tag' => '102',
        'location' => 'Corridor',
        'quantity' => 2,
        'width' => 72,
        'height' => 84,
        'product_category' => 'Acoustic Door',
        'manufacturer' => 'Krieger',
        'hardware_set' => 'Set B',
        'notes' => 'Pair',
        'sort_order' => 2,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.takeoffs.store'), [
            'project_id' => $project->id,
            'title' => 'GDS-2026-0001 Longacre — follow-up',
        ])
        ->assertRedirect();

    expect($job->fresh()->project_id)->toBe($project->id)
        ->and($job->openings()->count())->toBe(2);

    $this->actingAs($admin)
        ->get(route('admin.project-control.edit', $job))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connectedTakeoff.title', 'GDS-2026-0001 Longacre — A-600.00')
            ->where('connectedTakeoff.openings', 2)
            ->where('control.openings', function ($openings) {
                $rows = collect($openings);
                $first = $rows->firstWhere('mark', '101');

                return $rows->count() === 2
                    && $first['description'] === 'Lobby · Acoustic Door · Krieger'
                    && $first['size'] === '36 x 84 in'
                    && $first['hardware'] === 'Set A'
                    && $first['supplier'] === 'Krieger'
                    && $first['requirement'] === '45 min · STC 53'
                    && $first['notes'] === 'Single leaf'
                    && $first['quantity'] === '1.00';
            }));

    $this->actingAs($admin)
        ->get(route('admin.project-control.edit', $job))
        ->assertOk();

    expect($job->openings()->count())->toBe(2)
        ->and($job->openings()->whereNull('takeoff_opening_id')->count())->toBe(0)
        ->and($takeoff->openings()->count())->toBe(2);
});

it('copies a later takeoff door edit onto the linked job opening', function () {
    $admin = controlAdmin();
    $project = Project::query()->create([
        'name' => 'Door barn',
        'project_number' => 'GDS-2026-0410',
    ]);
    $job = ProjectControl::query()->create([
        'job_code' => 'J-410',
        'name' => 'Door barn',
        'pipeline_status' => 'active',
        'project_id' => $project->id,
    ]);
    $takeoff = Takeoff::query()->create([
        'project_id' => $project->id,
        'title' => 'Door barn takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
    ]);
    $door = $takeoff->openings()->create([
        'opening_type' => 'door',
        'tag' => 'D1',
        'location' => 'Lobby',
        'quantity' => 1,
        'width' => 36,
        'height' => 84,
        'dimension_unit' => 'in',
        'product_category' => 'Acoustic Door',
        'manufacturer' => 'Krieger',
        'hardware_set' => 'Set A',
        'notes' => 'Original leaf',
        'sort_order' => 1,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.project-control.edit', $job))
        ->assertOk();

    $opening = $job->openings()->first();
    $opening->forceFill([
        'procurement_status' => 'Not ordered',
        'unit_sell' => '1250.00',
    ])->save();

    $this->travel(2)->minutes();

    $door->update([
        'location' => 'Level 2',
        'quantity' => 2,
        'width' => 42,
        'height' => 90,
        'hardware_set' => 'Set B',
        'manufacturer' => 'Overly',
        'notes' => 'Revised leaf',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.project-control.edit', $job))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('control.openings.0', function ($row) {
            return $row['mark'] === 'D1'
                && $row['description'] === 'Level 2 · Acoustic Door · Overly'
                && $row['size'] === '42 x 90 in'
                && $row['quantity'] === '2.00'
                && $row['hardware'] === 'Set B'
                && $row['supplier'] === 'Overly'
                && $row['notes'] === 'Revised leaf'
                && $row['procurement_status'] === 'Not ordered'
                && $row['unit_sell'] === '1250.00';
        }));
});

it('adds the september jobs and their projects once', function () {
    $existing = Project::query()->create([
        'name' => 'Ebtech STC-48 Acoustic Door Quote',
    ]);

    app(ProjectControlSnapshot::class)->install();

    expect(ProjectControl::query()->count())->toBe(18)
        ->and(Project::query()->count())->toBe(18)
        ->and(Project::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($existing->name)])->count())->toBe(1)
        ->and(ProjectControl::query()->where('job_code', 'J-001')->value('project_id'))->toBe($existing->id)
        ->and(ProjectControl::query()->whereNull('project_id')->count())->toBe(0)
        ->and(ProjectControlOpening::query()->count())->toBe(46)
        ->and(ProjectControlTerm::query()->where('kind', 'pricing_class')->where('name', 'Supply Only')->count())->toBe(1);

    $edited = ProjectControl::query()->where('job_code', 'J-010')->first();
    $edited?->update(['name' => 'Edited academy']);

    app(ProjectControlSnapshot::class)->install();

    expect(ProjectControl::query()->count())->toBe(18)
        ->and(Project::query()->count())->toBe(18)
        ->and($edited?->fresh()->name)->toBe('Edited academy')
        ->and(ProjectControlOpening::query()->count())->toBe(46)
        ->and(ProjectControlTerm::query()->where('kind', 'pricing_class')->where('name', 'Supply Only')->count())->toBe(1);
});

it('shows a bid, quotation, and takeoff when the project has them', function () {
    $admin = controlAdmin();
    $project = Project::query()->create(['name' => 'Connected barn']);
    ProjectControl::query()->create([
        'job_code' => 'J-880',
        'name' => 'Connected barn',
        'pipeline_status' => 'active',
        'project_id' => $project->id,
    ]);
    ProjectControl::query()->create([
        'job_code' => 'J-881',
        'name' => 'Plain barn',
        'pipeline_status' => 'active',
    ]);
    $bid = Bid::query()->create(['project_id' => $project->id]);
    $quotation = Quotation::query()->create([
        'project_id' => $project->id,
        'title' => 'Connected quote',
    ]);
    $takeoff = Takeoff::query()->create([
        'project_id' => $project->id,
        'title' => 'Connected takeoff',
        'status' => 'draft',
        'pricing_method' => 'markup',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.project-control.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('jobs', function ($jobs) use ($bid, $quotation, $takeoff) {
            $rows = collect($jobs)->keyBy('job_code');

            return $rows['J-880']['records']['bid'] === route('admin.bids.show', $bid)
                && $rows['J-880']['records']['quotation'] === route('admin.quotations.show', $quotation)
                && $rows['J-880']['records']['takeoff'] === route('admin.takeoffs.show', $takeoff)
                && $rows['J-881']['records']['bid'] === null
                && $rows['J-881']['records']['quotation'] === null
                && $rows['J-881']['records']['takeoff'] === null;
        }));

    $export = $this->actingAs($admin)->get(route('admin.project-control.export'));
    $export->assertOk();
    $saved = tempnam(sys_get_temp_dir(), 'gds-records-');
    file_put_contents($saved, $export->streamedContent());
    $header = SimpleXlsx::read($saved)['Pipeline'][0] ?? [];

    expect($header)->toContain('Bid')
        ->and($header)->toContain('Quotation')
        ->and($header)->toContain('Takeoff');

    @unlink($saved);
});

test('a job can be turned into a project when no status exists yet', function () {
    $user = User::factory()->create(['level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id]);
    ProjectStatus::query()->delete();
    $job = ProjectControl::create([
        'job_code' => 'J-776', 'name' => 'Status Recovery Job', 'pipeline_status' => 'active',
    ]);

    $this->actingAs($user)
        ->post(route('admin.project-control.create-project', $job))
        ->assertRedirect();

    $project = $job->fresh()->project;

    expect(ProjectStatus::query()->count())->toBeGreaterThan(0)
        ->and($project)->not->toBeNull()
        ->and($project?->project_status_id)->toBe(ProjectStatus::idFor('lead'));
});

test('a job can be turned into a project once', function () {
    $user = User::factory()->create(['level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id]);
    ProjectStatus::firstOrCreate(['name' => 'Planned']);
    $job = ProjectControl::create([
        'job_code' => 'J-777', 'name' => 'Test Hospital', 'customer' => 'Acme Builders',
        'location' => '1 Main St, Austin TX', 'current_value' => 5000, 'pipeline_status' => 'active',
    ]);

    $this->actingAs($user)->post(route('admin.project-control.create-project', $job))->assertRedirect();

    $project = $job->fresh()->project;
    expect($project)->not->toBeNull()
        ->and($project->name)->toBe('Test Hospital')
        ->and($project->site_address_line_1)->toBe('1 Main St, Austin TX')
        ->and($project->contractors()->pluck('name')->all())->toBe(['Acme Builders']);

    $this->actingAs($user)->post(route('admin.project-control.create-project', $job));
    expect(Project::count())->toBe(1);
});

test('a job can be converted to a takeoff and creates its project', function () {
    $user = User::factory()->create(['level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id]);
    ProjectStatus::firstOrCreate(['name' => 'Planned']);
    $job = ProjectControl::create(['job_code' => 'J-778', 'name' => 'Takeoff Job', 'pipeline_status' => 'active']);

    $this->actingAs($user)->post(route('admin.project-control.create-takeoff', $job))->assertRedirect();

    $project = $job->fresh()->project;
    expect($project)->not->toBeNull()
        ->and(Takeoff::where('project_id', $project->id)->count())->toBe(1);

    $this->actingAs($user)->post(route('admin.project-control.create-takeoff', $job));
    expect(Takeoff::where('project_id', $project->id)->count())->toBe(1);
});

test('the tracker import keeps bid history and rows whose job is not on the main sheet', function () {
    $admin = controlAdmin();
    $path = tempnam(sys_get_temp_dir(), 'gds-history-').'.xlsx';
    SimpleXlsx::save([
        'Jobs & Bids' => [
            ['Gateway Door Systems Job Bid Inventory Tracker'],
            ['job id', 'Project / Job', 'Customer / Prime', 'Status', 'Current Value', 'Cash / Follow-Up Flag', 'Next Procurement / Sales Step', 'Counts in $1,927,725 Demonstrated Value?'],
            ['J-020', 'Hospital wing', 'Acme / Jane Porter', 'HOT LEAD 12/01/2026', '$2,500.00', 'Deposit | Call', 'Send the quote https://mail.google.com/mail/u/0/#inbox/abc', 'Yes*'],
            ['not a job', 'Skip me', 'Nobody', 'SUBMITTED', 'TBD', '', '', 'No'],
        ],
        'Bid Versions' => [
            ['Notes about versions'],
            ['Job ID', 'Bid / Quote Version', 'Date', 'Amount', 'Current?', 'Double-Count Rule', 'Document'],
            ['J-020', 'Base bid', '12/01/2026', '$2,500', 'Yes', 'Count at project level only', 'https://drive.google.com/file/d/base'],
            ['J-099', 'Alternate pair', '11/02/2026', '900', 'No', 'DO NOT ADD to the current quote', ''],
        ],
        'Lost Bids' => [
            ['Job ID', 'Project', 'Customer / Prime', 'Closed Date', 'Bid Value', 'Loss Reason', 'Competitor'],
            ['J-088', 'Old school', 'Northwind', '10/13/2026', '1500', 'Price', 'Rival Co'],
        ],
        'On Hold Bids' => [
            ['Job ID', 'Project', 'Customer', 'Hold Date', 'Hold Reason', 'Next Check-In Date'],
            ['J-020', 'Hospital wing', 'Acme', '09/01/2026', 'Waiting on drawings', '01/15/2027'],
        ],
    ], $path);

    $workbook = new UploadedFile($path, 'tracker.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => $workbook])
        ->assertRedirect()
        ->assertSessionHas('import_report', function (array $report): bool {
            return $report['tabs']['Jobs & Bids']['created'] === 1
                && $report['tabs']['Jobs & Bids']['skipped'] === 1
                && $report['tabs']['Bid Versions']['created'] === 2
                && $report['tabs']['Lost Bids']['created'] === 1
                && $report['tabs']['On Hold Bids']['created'] === 1
                && collect($report['warnings'])->contains(fn (string $warning): bool => str_contains($warning, 'TBD'));
        });

    $job = ProjectControl::query()->where('job_code', 'J-020')->first();

    expect($job)->not->toBeNull()
        ->and($job->pipeline_status)->toBe('active')
        ->and($job->status_note)->toBe('HOT LEAD 12/01/2026')
        ->and($job->customer_company)->toBe('Acme')
        ->and($job->customer_contact)->toBe('Jane Porter')
        ->and($job->current_value)->toBe('2500.00')
        ->and($job->follow_up_flags)->toBe(['Deposit', 'Call'])
        ->and($job->next_step_urls)->toBe(['https://mail.google.com/mail/u/0/#inbox/abc'])
        ->and($job->counts_in_master_value)->toBeTrue()
        ->and($job->counts_in_master_value_note)->toBe('Yes*')
        ->and($job->raw_import_payload)->not->toBeNull();

    $orphan = JobBidVersion::query()->where('job_code', 'J-099')->first();
    $lost = JobLostBid::query()->where('job_code', 'J-088')->first();
    $hold = JobOnHoldBid::query()->where('job_code', 'J-020')->first();

    expect($orphan)->not->toBeNull()
        ->and($orphan->project_control_id)->toBeNull()
        ->and($orphan->is_additive)->toBeFalse()
        ->and($lost->project_control_id)->toBeNull()
        ->and($lost->loss_reason)->toBe('Price')
        ->and($hold->project_control_id)->toBe($job->id)
        ->and($job->bidVersions)->toHaveCount(1)
        ->and($job->onHoldBids)->toHaveCount(1);

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => $workbook])
        ->assertRedirect()
        ->assertSessionHas('import_report', fn (array $report): bool => $report['tabs']['Jobs & Bids']['updated'] === 0
            && $report['tabs']['Bid Versions']['created'] === 0
            && $report['tabs']['Lost Bids']['created'] === 0);

    expect(JobBidVersion::query()->count())->toBe(2)
        ->and(JobLostBid::query()->count())->toBe(1)
        ->and(JobOnHoldBid::query()->count())->toBe(1);
});

test('a csv file imports the jobs tab', function () {
    $admin = controlAdmin();
    $path = tempnam(sys_get_temp_dir(), 'gds-csv-');
    file_put_contents($path, "\xEF\xBB\xBFJob ID,Project / Job,Customer / Prime,Status,Current Value\nJ-030,Warehouse,Prime Co,SUBMITTED,800\n");
    $workbook = new UploadedFile($path, 'jobs.csv', 'application/vnd.ms-excel', null, true);

    $this->actingAs($admin)
        ->post(route('admin.project-control.import'), ['workbook' => $workbook])
        ->assertRedirect()
        ->assertSessionHas('import_report', fn (array $report): bool => $report['tabs']['Jobs & Bids']['created'] === 1
            && collect($report['warnings'])->contains(fn (string $warning): bool => str_contains($warning, 'Lost Bids')));

    expect(ProjectControl::query()->where('job_code', 'J-030')->value('pipeline_status'))->toBe('active')
        ->and(ProjectControl::query()->where('job_code', 'J-030')->value('current_value'))->toBe('800.00');
});
