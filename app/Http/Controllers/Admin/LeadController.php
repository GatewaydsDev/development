<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Contractor;
use App\Models\Lead;
use App\Models\LeadDetail;
use App\Models\LeadForm;
use App\Models\LeadListing;
use App\Models\LeadReminder;
use App\Models\LeadRequestItem;
use App\Models\LeadSender;
use App\Models\Project;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Services\MicrosoftGraphMailService;
use App\Support\MailboxComposition;
use App\Exceptions\MicrosoftGraphException;
use App\Support\IntroductionEmailLayout;
use App\Support\LeadProcedure;
use App\Support\LeadRequestScan;
use App\Support\LeadViews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        if (! array_key_exists($status, Lead::STATUSES)) {
            $status = '';
        }

        return Inertia::render('Admin/Leads/Index', [
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => $this->choices(Lead::STATUSES),
            'leads' => $this->listing($search, $status),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Leads/Form', [
            'lead' => null,
            'today' => now()->toDateString(),
            'sources' => $this->choices(Lead::SOURCES),
            'statuses' => $this->choices(Lead::STATUSES),
            'partyRoles' => $this->partyRoles(),
            'senders' => $this->senders(),
            'contractors' => $this->contractors(),
            'phoneTypes' => Contractor::PHONE_TYPES,
            'projects' => $this->projects(),
            'followUpKinds' => $this->choices(LeadReminder::KINDS),
            'followUpTypes' => $this->choices(LeadReminder::TYPES),
            'followUpOutcomes' => $this->choices(LeadReminder::OUTCOMES),
            'requestKeywords' => LeadRequestScan::catalog(),
        ]);
    }

    public function storeSender(Request $request): RedirectResponse
    {
        $name = trim((string) $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ])['name']);

        $existing = LeadSender::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'That sender is already saved.');
        }

        LeadSender::query()->create(['name' => $name]);

        return back()->with('success', 'Sender saved.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $lead = $this->saveLead(null, [
            'user_id' => $request->user()?->id,
            ...$this->fields($data),
        ], [
            'form' => $data,
            'user_id' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.leads.show', $lead)
            ->with('success', 'Lead saved.');
    }

    public function show(Request $request, Lead $lead): Response
    {
        $detail = $this->detail($lead);
        $presented = $this->present($detail, true);

        return Inertia::render('Admin/Leads/Show', [
            'lead' => $presented,
            'reminders' => $presented['reminders'],
            'details' => $presented['details'],
            'followUpTypes' => $this->choices(LeadReminder::TYPES),
            'followUpOutcomes' => $this->choices(LeadReminder::OUTCOMES),
            ...$this->outgoingMail($presented, $presented['details']),
            ...$this->emailLibrary($request),
        ]);
    }

    public function updateEmail(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(['introduction', 'follow_up'])],
            'email_template_id' => ['nullable', 'integer', Rule::exists(EmailTemplate::class, 'id')],
        ]);

        $column = $data['kind'] === 'introduction' ? 'introduction_template_id' : 'follow_up_template_id';
        $this->saveLead($lead, [
            $column => $data['email_template_id'] ?: null,
        ]);

        return back()->with('success', 'Email template saved.');
    }

    public function emailPreview(Request $request, Lead $lead): JsonResponse
    {
        $kind = (string) $request->query('kind', '');
        abort_unless(in_array($kind, ['introduction', 'follow_up', 'template'], true), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $chosen = null;

        if ($kind === 'template') {
            $chosen = EmailTemplate::query()->availableTo($user)->whereKey($request->query('template'))->first();
            abort_unless($chosen instanceof EmailTemplate, 404);
        }

        return response()->json($this->mailDraft($user, $lead, $kind, $chosen));
    }

    public function sendPreparedEmail(Request $request, Lead $lead, MicrosoftGraphMailService $graph): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(['introduction', 'follow_up', 'template'])],
            'template_id' => ['required_if:kind,template', 'nullable', 'integer', Rule::exists(EmailTemplate::class, 'id')],
            'from' => ['required', 'string', 'max:255'],
            'to' => ['required', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ]);

        $to = $this->mailAddresses($data['to']);
        $cc = array_values(array_diff($this->mailAddresses($data['cc'] ?? ''), $to));

        if ($to === []) {
            throw ValidationException::withMessages([
                'to' => 'Add the customer email before sending.',
            ]);
        }

        $leftover = app(EmailTemplateRenderer::class)->leftoverPlaceholders($data['subject'].' '.$data['body']);

        if ($leftover !== []) {
            throw ValidationException::withMessages([
                'body' => 'Fill in or remove these placeholders before sending: {{'.implode('}}, {{', $leftover).'}}',
            ]);
        }

        $renderer = app(EmailTemplateRenderer::class);
        $companyName = $renderer->senderValues($user)['company_name'];
        $fromName = trim($data['from']);
        $body = $renderer->sanitize($this->useCompanyName($data['body'], $companyName, true));
        $subject = $this->useCompanyName($data['subject'], $companyName, false);
        $type = $body !== strip_tags($body) ? 'HTML' : 'Text';
        $composed = app(MailboxComposition::class)->apply($user, $body, $type, []);

        try {
            $graph->actingAs($user)->regarding($lead, $data['kind'])->sendComposed(
                '',
                $to,
                $subject,
                $composed['content'],
                $composed['type'],
                $cc,
                [],
                'normal',
                [],
                $fromName,
            );
        } catch (MicrosoftGraphException $exception) {
            throw ValidationException::withMessages([
                'body' => $exception->getMessage(),
            ]);
        }

        if ($data['kind'] === 'template') {
            return back()->with('success', 'Email sent.');
        }

        $kind = $data['kind'];
        $updates = [
            $kind === 'introduction' ? 'introduction_sent_at' : 'follow_up_sent_at' => now(),
            $kind === 'introduction' ? 'introduction_sent_by_id' : 'follow_up_sent_by_id' => $user->id,
        ];
        $template = $this->mailTemplate($user, $lead, $kind);

        if ($template instanceof EmailTemplate) {
            $updates[$kind === 'introduction' ? 'introduction_template_id' : 'follow_up_template_id'] = $template->id;
        }

        if ($kind === 'introduction' && $lead->status === 'new') {
            $updates['status'] = 'introduction_sent';
        }

        $this->saveLead($lead, $updates);

        $label = $kind === 'introduction' ? 'Introduction email' : 'Follow-up email';

        return back()->with('success', $label.' sent.');
    }

    public function storeReminder(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(array_keys(LeadReminder::KINDS))],
            'note' => ['nullable', 'string', 'max:2000'],
            'remind_at' => ['required', 'date'],
        ]);

        $note = trim((string) ($data['note'] ?? ''));
        $reminders = $this->reminderPayload($lead);
        $reminders[] = [
            'user_id' => $request->user()?->id,
            'kind' => $data['kind'],
            'note' => $note === '' ? null : $note,
            'date' => substr((string) $data['remind_at'], 0, 10),
            'remind_at' => $data['remind_at'],
        ];
        $this->saveLead($lead, [], ['reminders' => $reminders]);

        return back()->with('success', 'Follow-up saved.');
    }

    public function destroyReminder(Lead $lead, LeadReminder $reminder): RedirectResponse
    {
        abort_unless((int) $reminder->lead_id === (int) $lead->id, 404);

        if (LeadProcedure::available()) {
            $reminders = array_values(array_filter(
                $this->reminderPayload($lead),
                fn (array $row): bool => (string) ($row['uuid'] ?? '') !== (string) $reminder->uuid,
            ));
            $this->saveLead($lead, [], ['reminders' => $reminders]);
        } else {
            $reminder->delete();
        }

        return back()->with('success', 'Follow-up removed.');
    }

    public function storeDetail(Request $request, Lead $lead): RedirectResponse
    {
        $data = $this->detailRules($request->validate([
            'label' => ['required', 'string', 'max:255'],
            'value' => ['required', 'string', 'max:2000'],
        ]));

        $details = $this->detailPayload($lead);
        $details[] = [
            'label' => $data['label'],
            'value' => $data['value'],
            'position' => count($details),
        ];
        $this->saveLead($lead, [], ['details' => $details]);

        return back()->with('success', 'Information saved.');
    }

    public function destroyDetail(Lead $lead, LeadDetail $detail): RedirectResponse
    {
        abort_unless((int) $detail->lead_id === (int) $lead->id, 404);

        if (LeadProcedure::available()) {
            $details = array_values(array_filter(
                $this->detailPayload($lead),
                fn (array $row): bool => (string) ($row['uuid'] ?? '') !== (string) $detail->uuid,
            ));
            $this->saveLead($lead, [], ['details' => $details]);
        } else {
            $detail->delete();
        }

        return back()->with('success', 'Information removed.');
    }

    public function edit(Lead $lead): Response
    {
        $detail = $this->detail($lead);
        $presented = $this->present($detail, true);

        return Inertia::render('Admin/Leads/Form', [
            'lead' => $presented,
            'details' => $presented['details'],
            'followUps' => $this->formReminders($detail),
            'today' => now()->toDateString(),
            'sources' => $this->choices(Lead::SOURCES),
            'statuses' => $this->choices(Lead::STATUSES),
            'partyRoles' => $this->partyRoles(),
            'senders' => $this->senders(),
            'contractors' => $this->contractors(),
            'phoneTypes' => Contractor::PHONE_TYPES,
            'projects' => $this->projects(),
            'followUpKinds' => $this->choices(LeadReminder::KINDS),
            'followUpTypes' => $this->choices(LeadReminder::TYPES),
            'followUpOutcomes' => $this->choices(LeadReminder::OUTCOMES),
            'requestKeywords' => LeadRequestScan::catalog(),
        ]);
    }

    public function decideRequestItem(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'term' => ['required_without:all', 'nullable', 'string', 'max:5000'],
            'all' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::in(LeadRequestItem::STATUSES)],
        ]);

        $findings = LeadRequestScan::findings($lead->message);
        $needle = LeadRequestScan::selectionIn($lead->message, (string) ($data['term'] ?? ''));
        $targets = $request->boolean('all')
            ? $findings
            : array_values(array_filter(
                $findings,
                fn (array $finding): bool => $needle !== null && LeadRequestScan::collapse($finding['term']) === $needle,
            ));

        if ($targets === [] && ! $request->boolean('all') && $needle !== null) {
            $items = $this->requestItemPayload($lead);
            $found = false;

            foreach ($items as $index => $item) {
                if (LeadRequestScan::collapse((string) ($item['term'] ?? '')) === $needle) {
                    $items[$index]['status'] = $data['status'];
                    $found = true;
                }
            }

            if (! $found) {
                $items[] = [
                    'term' => $needle,
                    'group_label' => 'Selected',
                    'excerpt' => $needle,
                    'status' => $data['status'],
                    'position' => count($items),
                ];
            }

            $this->saveLead($lead, [], ['request_items' => $items]);

            return back()->with('success', $data['status'] === LeadRequestItem::APPROVED ? 'Request item approved.' : 'Request item updated.');
        }

        if ($targets === []) {
            throw ValidationException::withMessages([
                'term' => 'That item is not in the request.',
            ]);
        }

        $items = $request->boolean('all') ? [] : $this->requestItemPayload($lead);
        $byTerm = [];

        foreach ($items as $item) {
            $byTerm[LeadRequestScan::collapse((string) ($item['term'] ?? ''))] = $item;
        }

        foreach (array_values($targets) as $position => $finding) {
            $byTerm[LeadRequestScan::collapse($finding['term'])] = [
                'term' => $finding['term'],
                'group_label' => $finding['group'],
                'excerpt' => $finding['excerpt'],
                'status' => $data['status'],
                'position' => $position,
            ];
        }

        $this->saveLead($lead, [], ['request_items' => array_values($byTerm)]);

        return back()->with('success', $data['status'] === LeadRequestItem::APPROVED ? 'Request item approved.' : 'Request item updated.');
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $data = $this->validated($request);
        $lead = $this->saveLead($lead, $this->fields($data), [
            'form' => $data,
            'user_id' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.leads.show', $lead)
            ->with('success', 'Lead updated.');
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        if (LeadProcedure::available()) {
            LeadProcedure::delete($lead);
        } else {
            $lead->delete();
        }

        return redirect()
            ->route('admin.leads.index')
            ->with('success', 'Lead removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $followUps = $request->input('follow_ups');

        if (is_array($followUps)) {
            $request->merge([
                'follow_ups' => array_map(function (mixed $row): array {
                    $row = is_array($row) ? $row : [];

                    foreach (['type', 'subject', 'outcome', 'note', 'next_on'] as $key) {
                        if (trim((string) ($row[$key] ?? '')) === '') {
                            $row[$key] = null;
                        }
                    }

                    return $row;
                }, $followUps),
            ]);
        }

        $data = $request->validate([
            'lead_sender_id' => ['required', 'integer', 'exists:lead_senders,id'],
            'party_role' => ['nullable', Rule::in([Contractor::ROLE_CONTRACTOR, Contractor::ROLE_SUBCONTRACTOR])],
            'contractor_id' => ['nullable', 'integer', 'exists:contractors,id'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'source' => ['required', Rule::in(array_keys(Lead::SOURCES))],
            'job_name' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'information' => ['nullable', 'string', 'max:5000'],
            'arrival_phone' => ['nullable', 'string', 'max:50'],
            'email_from' => ['nullable', 'string', 'max:2000'],
            'email_sent_at' => ['nullable', 'date'],
            'email_to' => ['nullable', 'string', 'max:5000'],
            'email_cc' => ['nullable', 'string', 'max:5000'],
            'email_subject' => ['nullable', 'string', 'max:2000'],
            'arrival_website' => ['nullable', 'string', 'max:255'],
            'referred_by' => ['nullable', 'string', 'max:255'],
            'arrival_detail' => ['nullable', 'string', 'max:5000'],
            'message' => ['nullable', 'string', 'max:20000'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
            'received_on' => ['required', 'date'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'details' => ['nullable', 'array'],
            'details.*.label' => ['required', 'string', 'max:255'],
            'details.*.value' => ['required', 'string', 'max:2000'],
            'follow_ups' => ['nullable', 'array'],
            'follow_ups.*.date' => ['required', 'date'],
            'follow_ups.*.kind' => ['nullable', 'string', Rule::in(array_keys(LeadReminder::KINDS))],
            'follow_ups.*.type' => ['nullable', 'string', Rule::in(array_keys(LeadReminder::TYPES))],
            'follow_ups.*.subject' => ['nullable', 'string', 'max:255'],
            'follow_ups.*.outcome' => ['nullable', 'string', Rule::in(array_keys(LeadReminder::OUTCOMES))],
            'follow_ups.*.note' => ['nullable', 'string', 'max:2000'],
            'follow_ups.*.next_on' => ['nullable', 'date'],
            'request_items' => ['nullable', 'array'],
            'request_items.*.term' => ['required', 'string', 'max:5000'],
            'request_items.*.status' => ['required', Rule::in(LeadRequestItem::STATUSES)],
        ]);

        if (isset($data['details'])) {
            $data['details'] = $this->checkedDetails($data['details']);
        }

        $company = trim((string) ($data['company_name'] ?? ''));
        $contact = trim((string) ($data['contact_name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));

        if (($contact !== '' || $email !== '' || $phone !== '') && empty($data['contractor_id']) && $company === '') {
            throw ValidationException::withMessages([
                'company_name' => 'Choose the contractor or subcontractor for this contact.',
            ]);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $text = function (string $key) use ($data): ?string {
            $value = trim((string) ($data[$key] ?? ''));

            return $value === '' ? null : $value;
        };

        $party = $this->party($data, $text);

        return [
            'lead_sender_id' => (int) $data['lead_sender_id'],
            'contractor_id' => $party['contractor_id'],
            'contractor_contact_id' => $party['contractor_contact_id'],
            'source' => $data['source'],
            'job_name' => $text('job_name'),
            'city' => $text('city'),
            'information' => $text('information'),
            ...$this->arrival($data, $text),
            'message' => $text('message'),
            'notes' => $text('notes'),
            'status' => $data['status'],
            'received_on' => $data['received_on'],
            'project_id' => $data['project_id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(string): ?string  $text
     * @return array{contractor_id: ?int, contractor_contact_id: ?int}
     */
    private function party(array $data, callable $text): array
    {
        $company = $text('company_name');
        $contactName = $text('contact_name');
        $email = $text('email');
        $phone = $text('phone');
        $role = ($data['party_role'] ?? '') === Contractor::ROLE_SUBCONTRACTOR
            ? Contractor::ROLE_SUBCONTRACTOR
            : Contractor::ROLE_CONTRACTOR;
        $contractor = null;

        if (! empty($data['contractor_id'])) {
            $contractor = Contractor::query()->find($data['contractor_id']);
        }

        if ($contractor === null && $company !== null) {
            $contractor = Contractor::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($company)])
                ->first();
        }

        if ($contractor === null && $company !== null) {
            $contractor = Contractor::query()->create([
                'name' => $company,
                'role' => $role,
            ]);
        }

        if ($contractor === null) {
            return ['contractor_id' => null, 'contractor_contact_id' => null];
        }

        if (in_array($contractor->role, [Contractor::ROLE_CONTRACTOR, Contractor::ROLE_SUBCONTRACTOR], true) && $contractor->role !== $role) {
            $contractor->update(['role' => $role]);
        }

        if ($contactName === null && $email === null && $phone === null) {
            return ['contractor_id' => $contractor->id, 'contractor_contact_id' => null];
        }

        $contact = $contractor->contacts()
            ->when(
                $contactName !== null,
                fn ($query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $contactName)]),
                fn ($query) => $query->where('is_primary', true),
            )
            ->first();

        if ($contact === null) {
            $contact = $contractor->contacts()->create([
                'name' => $contactName ?? $contractor->name,
                'email' => $email,
                'phone_number' => $phone,
                'phone_type' => $phone !== null ? 'office' : null,
                'is_primary' => ! $contractor->contacts()->exists(),
            ]);
        } else {
            $contact->update([
                'email' => $email,
                'phone_number' => $phone,
                'phone_type' => $phone !== null ? 'office' : null,
            ]);
        }

        return [
            'contractor_id' => $contractor->id,
            'contractor_contact_id' => $contact->id,
        ];
    }

    private function listing(string $search, string $status)
    {
        $usesView = LeadViews::available();
        $query = $usesView
            ? LeadListing::query()->select([
                'id',
                'uuid',
                'status',
                'received_on',
                'sender_name',
                'company_name',
                'contact_name',
                'phone',
                'job_name',
                'city',
                'information',
                'arrival_detail',
                'email',
                'arrival_phone',
                'email_from',
                'email_to',
                'email_cc',
                'email_subject',
                'arrival_website',
                'referred_by',
                'project_uuid',
                'project_name',
                'project_number',
                'recorded_by',
                'introduction_sent_at',
                'follow_up_sent_at',
                'introduction_sent_by',
                'follow_up_sent_by',
                'introduction_template_name',
                'follow_up_template_name',
                'approved',
            ])
            : Lead::query()->with([
                'user:id,name',
                'introductionSender:id,name',
                'followUpSender:id,name',
                'sender:id,name',
                'contractor:id,name,role',
                'contractorContact:id,name,email,phone_number',
                'project:id,uuid,name,project_number',
            ]);

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($inner) use ($like, $query): void {
                $inner->where('job_name', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('arrival_phone', 'like', $like)
                    ->orWhere('email_from', 'like', $like)
                    ->orWhere('email_to', 'like', $like)
                    ->orWhere('email_cc', 'like', $like)
                    ->orWhere('email_subject', 'like', $like)
                    ->orWhere('arrival_website', 'like', $like)
                    ->orWhere('referred_by', 'like', $like);

                $inner->orWhere('information', 'like', $like)
                    ->orWhere('arrival_detail', 'like', $like);

                if ($query->getModel() instanceof LeadListing) {
                    $inner->orWhere('recorded_by', 'like', $like);
                }

                if ($query instanceof Builder && $query->getModel() instanceof Lead) {
                    $inner->orWhereHas('sender', function ($sender) use ($like): void {
                        $sender->where('name', 'like', $like);
                    })->orWhereHas('contractor', function ($contractor) use ($like): void {
                        $contractor->where('name', 'like', $like);
                    })->orWhereHas('contractorContact', function ($contact) use ($like): void {
                        $contact->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone_number', 'like', $like);
                    })->orWhereHas('project', function ($project) use ($like): void {
                        $project->where('name', 'like', $like)
                            ->orWhere('project_number', 'like', $like);
                    })->orWhereHas('user', function ($user) use ($like): void {
                        $user->where('name', 'like', $like);
                    });

                    return;
                }

                $inner->orWhere('sender_name', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('project_name', 'like', $like)
                    ->orWhere('project_number', 'like', $like);
            });
        }

        $query->orderByDesc('received_on')->orderByDesc('id');

        if ($usesView && $search === '') {
            $total = DB::table('leads')
                ->when($status !== '', fn ($rows) => $rows->where('status', $status))
                ->count();
            $perPage = 15;
            $page = LengthAwarePaginator::resolveCurrentPage();

            $pageRows = $query->forPage($page, $perPage)->get();
            if (! $usesView) {
                $this->attachSentTemplateNames($pageRows);
                $this->attachApprovedRequests($pageRows);
            }

            return (new LengthAwarePaginator(
                $pageRows->map(fn (object $row): array => $this->presentList($row))->all(),
                $total,
                $perPage,
                $page,
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'pageName' => 'page',
                ],
            ))->withQueryString();
        }

        $paginator = $query->paginate(15)->withQueryString();
        if (! $usesView) {
            $this->attachSentTemplateNames($paginator->getCollection());
            $this->attachApprovedRequests($paginator->getCollection());
        }

        return $paginator->through(fn (object $row): array => $this->presentList($row));
    }

    private function attachSentTemplateNames(iterable $rows): void
    {
        $ids = collect($rows)->pluck('id')->map(fn (mixed $id): int => (int) $id)->filter()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $names = DB::table('leads')
            ->leftJoin('contact_directory_email_templates as introduction_templates', 'introduction_templates.id', '=', 'leads.introduction_template_id')
            ->leftJoin('contact_directory_email_templates as follow_templates', 'follow_templates.id', '=', 'leads.follow_up_template_id')
            ->whereIn('leads.id', $ids->all())
            ->get([
                'leads.id',
                'introduction_templates.name as introduction_template_name',
                'follow_templates.name as follow_up_template_name',
            ])
            ->keyBy(fn (object $row): int => (int) $row->id);

        foreach ($rows as $row) {
            $match = $names->get((int) $row->id);
            $row->introduction_template_name = $match->introduction_template_name ?? null;
            $row->follow_up_template_name = $match->follow_up_template_name ?? null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentList(object $row): array
    {
        $fromLead = $row instanceof Lead;
        $status = (string) $row->status;

        return [
            'uuid' => $row->uuid,
            'sender_name' => $fromLead ? $row->sender?->name : $row->sender_name,
            'company_name' => $fromLead ? $row->contractor?->name : $row->company_name,
            'contact_name' => $fromLead ? $row->contractorContact?->name : $row->contact_name,
            'phone' => $fromLead ? $row->contractorContact?->phone_number : $row->phone,
            'job_name' => $row->job_name,
            'status' => $status,
            'status_label' => Lead::STATUSES[$status] ?? $status,
            'received_on' => $this->day($row->received_on),
            'project_name' => $fromLead ? $row->project?->name : $row->project_name,
            'project_uuid' => $fromLead ? $row->project?->uuid : $row->project_uuid,
            'introduction_sent_at' => $this->sentAt($row->introduction_sent_at ?? null),
            'follow_up_sent_at' => $this->sentAt($row->follow_up_sent_at ?? null),
            'introduction_sent_by' => $fromLead ? $row->introductionSender?->name : ($row->introduction_sent_by ?? null),
            'follow_up_sent_by' => $fromLead ? $row->followUpSender?->name : ($row->follow_up_sent_by ?? null),
            'introduction_sent_type' => $this->mailTypeName($row->introduction_template_name ?? null),
            'follow_up_sent_type' => $this->mailTypeName($row->follow_up_template_name ?? null),
            'approved' => array_values(LeadViews::json($row->approved ?? [])),
        ];
    }

    private function attachApprovedRequests(iterable $rows): void
    {
        $ids = collect($rows)->pluck('id')->map(fn (mixed $id): int => (int) $id)->filter()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $grouped = [];

        DB::table('lead_request_items')
            ->whereIn('lead_id', $ids->all())
            ->where('status', LeadRequestItem::APPROVED)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['lead_id', 'term'])
            ->each(function (object $item) use (&$grouped): void {
                $term = trim((string) (preg_replace('/\s+/', ' ', (string) $item->term) ?? ''));

                if ($term !== '') {
                    $grouped[(int) $item->lead_id][] = $term;
                }
            });

        foreach ($rows as $row) {
            $row->approved = $grouped[(int) $row->id] ?? [];
        }
    }

    private function mailTypeName(mixed $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : $name;
    }

    private function detail(Lead $lead): object
    {
        if (LeadViews::available()) {
            $form = LeadForm::query()->whereKey($lead->id)->first();

            if ($form !== null) {
                return $form;
            }
        }

        return $lead->load([
            'user:id,name',
            'sender:id,name',
            'contractor:id,name,role',
            'contractorContact:id,name,email,phone_number',
            'project:id,uuid,name,project_number',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(object $row, bool $detail = false): array
    {
        $fromLead = $row instanceof Lead;
        $status = (string) $row->status;
        $source = (string) $row->source;
        $role = $fromLead ? $row->contractor?->role : $row->party_role;
        $payload = [
            'uuid' => $row->uuid,
            'lead_sender_id' => $row->lead_sender_id ? (int) $row->lead_sender_id : null,
            'sender_name' => $fromLead ? $row->sender?->name : $row->sender_name,
            'contractor_id' => $row->contractor_id ? (int) $row->contractor_id : null,
            'introduction_template_id' => $row->introduction_template_id ? (int) $row->introduction_template_id : null,
            'follow_up_template_id' => $row->follow_up_template_id ? (int) $row->follow_up_template_id : null,
            'company_name' => $fromLead ? $row->contractor?->name : $row->company_name,
            'party_role' => $role,
            'party_label' => Contractor::roleLabel(is_string($role) ? $role : null),
            'contact_name' => $fromLead ? $row->contractorContact?->name : $row->contact_name,
            'email' => $fromLead ? $row->contractorContact?->email : $row->email,
            'phone' => $fromLead ? $row->contractorContact?->phone_number : $row->phone,
            'source' => $source,
            'source_label' => Lead::SOURCES[$source] ?? $source,
            'job_name' => $row->job_name,
            'city' => $row->city,
            'information' => $row->information,
            'arrival_phone' => $row->arrival_phone,
            'email_from' => $row->email_from,
            'email_sent_at' => $this->sentAt($row->email_sent_at),
            'email_to' => $row->email_to,
            'email_cc' => $row->email_cc,
            'email_subject' => $row->email_subject,
            'arrival_website' => $row->arrival_website,
            'referred_by' => $row->referred_by,
            'arrival_detail' => $row->arrival_detail,
            'status' => $status,
            'status_label' => Lead::STATUSES[$status] ?? $status,
            'received_on' => $this->day($row->received_on),
            'recorded_by' => $fromLead ? $row->user?->name : $row->recorded_by,
            'project_id' => $row->project_id ? (int) $row->project_id : null,
            'project_name' => $fromLead ? $row->project?->name : $row->project_name,
            'project_number' => $fromLead ? $row->project?->project_number : $row->project_number,
            'project_uuid' => $fromLead ? $row->project?->uuid : $row->project_uuid,
            'introduction_sent_at' => $this->sentAt($row->introduction_sent_at ?? null),
            'follow_up_sent_at' => $this->sentAt($row->follow_up_sent_at ?? null),
        ];

        if ($detail) {
            $payload['message'] = $row->message;
            $payload['notes'] = $row->notes;
            $savedLead = Lead::query()->find($row->id) ?? new Lead;
            $payload['details'] = $row instanceof LeadForm
                ? $this->detailsFromView($row)
                : $this->details($savedLead);
            $payload['request_items'] = $row instanceof LeadForm
                ? LeadRequestScan::forLead($savedLead, LeadViews::json($row->request_items))
                : LeadRequestScan::forLead($savedLead);
            $payload['reminders'] = $this->remindersFrom($row);
        }

        return $payload;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    /**
     * @return list<array{uuid: string, kind: string, kind_label: string, note: ?string, remind_at: string}>
     */
    /**
     * @return list<array{uuid: string, label: string, value: string}>
     */
    private function details(Lead $lead): array
    {
        if (! $lead->exists) {
            return [];
        }

        return $lead->details()
            ->get()
            ->map(fn (LeadDetail $detail): array => [
                'uuid' => $detail->uuid,
                'label' => $detail->label,
                'value' => $detail->value,
            ])
            ->all();
    }

    /**
     * @return list<array{uuid: mixed, label: mixed, value: mixed}>
     */
    private function detailsFromView(LeadForm $form): array
    {
        return array_map(fn (array $detail): array => [
            'uuid' => $detail['uuid'] ?? null,
            'label' => $detail['label'] ?? '',
            'value' => $detail['value'] ?? '',
        ], LeadViews::json($form->details));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $children
     */
    private function saveLead(?Lead $lead, array $fields, array $children = []): Lead
    {
        $form = is_array($children['form'] ?? null) ? $children['form'] : null;
        $userId = isset($children['user_id']) ? (int) $children['user_id'] : null;
        $details = array_key_exists('details', $children) ? $children['details'] : null;
        $reminders = array_key_exists('reminders', $children) ? $children['reminders'] : null;
        $requestItems = array_key_exists('request_items', $children) ? $children['request_items'] : null;

        if ($form !== null) {
            $details ??= $form['details'] ?? null;
            $reminders ??= $this->followUpPayload($form['follow_ups'] ?? null, $userId);
            $requestItems ??= $this->requestItemsForSave($lead, $form['request_items'] ?? null, (string) ($fields['message'] ?? $lead?->message ?? ''));
        }

        if (LeadProcedure::available()) {
            $payload = $fields;

            if (is_array($details)) {
                $payload['details'] = array_values($details);
            }

            if (is_array($reminders)) {
                $payload['reminders'] = array_values($reminders);
            }

            if (is_array($requestItems)) {
                $payload['request_items'] = array_values($requestItems);
            }

            return $lead === null
                ? LeadProcedure::insert($payload)
                : LeadProcedure::update($lead, $payload);
        }

        if ($lead === null) {
            $lead = Lead::query()->create($fields);
        } elseif ($fields !== []) {
            $lead->update($fields);
        }

        $this->syncDetails($lead, is_array($details) ? $details : null);
        $this->syncFollowUps($lead, is_array($reminders) ? array_map(fn (array $row): array => [
            'date' => $row['date'] ?? substr((string) ($row['remind_at'] ?? ''), 0, 10),
            'kind' => $row['kind'] ?? 'follow_up',
            'type' => $row['type'] ?? $row['follow_up_type'] ?? null,
            'subject' => $row['subject'] ?? null,
            'outcome' => $row['outcome'] ?? null,
            'note' => $row['note'] ?? null,
            'next_on' => $row['next_on'] ?? null,
        ], $reminders) : null, $userId);
        $this->syncRequestItems($lead, is_array($requestItems) ? array_map(fn (array $row): array => [
            'term' => $row['term'] ?? '',
            'status' => $row['status'] ?? LeadRequestItem::PENDING,
        ], $requestItems) : null);

        return $lead->fresh() ?? $lead;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function detailPayload(Lead $lead): array
    {
        if (LeadViews::available()) {
            $form = LeadForm::query()->whereKey($lead->id)->first();

            if ($form !== null) {
                return LeadViews::json($form->details);
            }
        }

        return $lead->details()->get()->map(fn (LeadDetail $detail): array => [
            'uuid' => $detail->uuid,
            'label' => $detail->label,
            'value' => $detail->value,
            'position' => $detail->position,
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reminderPayload(Lead $lead): array
    {
        if (LeadViews::available()) {
            $form = LeadForm::query()->whereKey($lead->id)->first();

            if ($form !== null) {
                return LeadViews::json($form->reminders);
            }
        }

        return $lead->reminders()->get()->map(fn (LeadReminder $reminder): array => [
            'uuid' => $reminder->uuid,
            'user_id' => $reminder->user_id,
            'kind' => $reminder->kind,
            'type' => $reminder->follow_up_type,
            'subject' => $reminder->subject,
            'outcome' => $reminder->outcome,
            'note' => $reminder->note,
            'date' => $reminder->remind_at?->format('Y-m-d'),
            'remind_at' => $reminder->remind_at?->format('Y-m-d H:i:s'),
            'next_on' => $reminder->next_on?->format('Y-m-d'),
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function requestItemPayload(Lead $lead): array
    {
        if (LeadViews::available()) {
            $form = LeadForm::query()->whereKey($lead->id)->first();

            if ($form !== null) {
                return LeadViews::json($form->request_items);
            }
        }

        return $lead->requestItems()->orderBy('position')->orderBy('id')->get()->map(fn (LeadRequestItem $item): array => [
            'term' => $item->term,
            'group_label' => $item->group_label,
            'excerpt' => $item->excerpt,
            'status' => $item->status,
            'position' => $item->position,
        ])->all();
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     * @return list<array<string, mixed>>|null
     */
    private function followUpPayload(?array $rows, ?int $userId): ?array
    {
        if ($rows === null) {
            return null;
        }

        return array_map(function (array $row) use ($userId): array {
            $saved = $this->followUpRow($row, $userId);

            return [
                ...$saved,
                'date' => $row['date'] ?? null,
                'type' => $saved['follow_up_type'],
            ];
        }, array_values($rows));
    }

    /**
     * @param  list<array<string, mixed>>|null  $decisions
     * @return list<array<string, mixed>>
     */
    private function requestItemsForSave(?Lead $lead, ?array $decisions, string $message): array
    {
        $findings = LeadRequestScan::findings($message);
        $chosen = [];

        foreach ($decisions ?? [] as $decision) {
            $term = LeadRequestScan::collapse((string) ($decision['term'] ?? ''));
            $status = (string) ($decision['status'] ?? '');

            if ($term !== '' && in_array($status, LeadRequestItem::STATUSES, true)) {
                $chosen[$term] = $status;
            }
        }

        $kept = $lead?->exists ? $this->requestItemPayload($lead) : [];
        $keptByTerm = [];

        foreach ($kept as $item) {
            $keptByTerm[LeadRequestScan::collapse((string) ($item['term'] ?? ''))] = $item;
        }

        $items = [];
        $used = [];

        foreach (array_values($findings) as $position => $finding) {
            $key = LeadRequestScan::collapse($finding['term']);
            $status = $chosen[$key] ?? $chosen[$finding['term']] ?? ($keptByTerm[$key]['status'] ?? LeadRequestItem::PENDING);

            if (! in_array($status, LeadRequestItem::STATUSES, true)) {
                $status = LeadRequestItem::PENDING;
            }

            $used[$key] = true;
            $items[] = [
                'term' => $finding['term'],
                'group_label' => $finding['group'],
                'excerpt' => $finding['excerpt'],
                'status' => $status,
                'position' => $position,
            ];
        }

        $extras = $decisions === null ? [] : $chosen;

        if ($decisions === null) {
            foreach ($kept as $item) {
                if (($item['group_label'] ?? '') !== 'Selected') {
                    continue;
                }

                $key = LeadRequestScan::collapse((string) ($item['term'] ?? ''));

                if ($key !== '') {
                    $extras[$key] = $item['status'] ?? LeadRequestItem::PENDING;
                }
            }
        }

        $position = count($findings);

        foreach ($extras as $term => $status) {
            $matched = LeadRequestScan::selectionIn($message, (string) $term);

            if ($matched === null || isset($used[$matched]) || ! in_array($status, LeadRequestItem::STATUSES, true)) {
                continue;
            }

            $used[$matched] = true;
            $items[] = [
                'term' => $matched,
                'group_label' => 'Selected',
                'excerpt' => $matched,
                'status' => $status,
                'position' => $position,
            ];
            $position++;
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>|null  $details
     */
    /**
     * @param  list<array<string, mixed>>|null  $decisions
     */
    private function syncRequestItems(Lead $lead, ?array $decisions): void
    {
        $findings = LeadRequestScan::findings($lead->message);
        $chosen = [];

        foreach ($decisions ?? [] as $decision) {
            $term = LeadRequestScan::collapse((string) ($decision['term'] ?? ''));
            $status = (string) ($decision['status'] ?? '');

            if ($term !== '' && in_array($status, LeadRequestItem::STATUSES, true)) {
                $chosen[$term] = $status;
            }
        }

        $kept = $lead->requestItems()->get();
        $keptByTerm = $kept->keyBy(fn (LeadRequestItem $item): string => LeadRequestScan::collapse($item->term));
        $lead->requestItems()->delete();
        $used = [];

        foreach (array_values($findings) as $position => $finding) {
            $key = LeadRequestScan::collapse($finding['term']);
            $status = $chosen[$key] ?? $chosen[$finding['term']] ?? $keptByTerm->get($key)?->status ?? LeadRequestItem::PENDING;

            if (! in_array($status, LeadRequestItem::STATUSES, true)) {
                $status = LeadRequestItem::PENDING;
            }

            $used[$key] = true;
            $lead->requestItems()->create([
                'term' => $finding['term'],
                'group_label' => $finding['group'],
                'excerpt' => $finding['excerpt'],
                'status' => $status,
                'position' => $position,
            ]);
        }

        $extras = $decisions === null ? [] : $chosen;

        if ($decisions === null) {
            foreach ($kept as $item) {
                if ($item->group_label !== 'Selected') {
                    continue;
                }

                $key = LeadRequestScan::collapse($item->term);

                if ($key !== '') {
                    $extras[$key] = $item->status;
                }
            }
        }

        $position = count($findings);

        foreach ($extras as $term => $status) {
            $matched = LeadRequestScan::selectionIn($lead->message, (string) $term);

            if ($matched === null || isset($used[$matched]) || ! in_array($status, LeadRequestItem::STATUSES, true)) {
                continue;
            }

            $used[$matched] = true;
            $lead->requestItems()->create([
                'term' => $matched,
                'group_label' => 'Selected',
                'excerpt' => $matched,
                'status' => $status,
                'position' => $position,
            ]);
            $position++;
        }
    }

    private function syncDetails(Lead $lead, ?array $details): void
    {
        if ($details === null) {
            return;
        }

        $lead->details()->delete();

        foreach (array_values($details) as $position => $detail) {
            $lead->details()->create([
                'label' => $detail['label'],
                'value' => $detail['value'],
                'position' => $position,
            ]);
        }
    }

    /**
     * @param  array{label: string, value: string}  $detail
     * @return array{label: string, value: string}
     */
    private function detailRules(array $detail): array
    {
        $label = trim($detail['label']);
        $value = trim($detail['value']);

        if (LeadDetail::isEmailLabel($label) && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages([
                'value' => 'Enter the email address for '.$label.'.',
            ]);
        }

        return ['label' => $label, 'value' => $value];
    }

    /**
     * @param  list<array<string, mixed>>  $details
     * @return list<array{label: string, value: string}>
     */
    private function checkedDetails(array $details): array
    {
        $checked = [];

        foreach ($details as $index => $detail) {
            $label = trim((string) ($detail['label'] ?? ''));
            $value = trim((string) ($detail['value'] ?? ''));

            if (LeadDetail::isEmailLabel($label) && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages([
                    "details.{$index}.value" => 'Enter the email address for '.$label.'.',
                ]);
            }

            $checked[] = ['label' => $label, 'value' => $value];
        }

        return $checked;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function remindersFrom(object $row): array
    {
        if ($row instanceof LeadForm) {
            return $this->presentReminders(LeadViews::json($row->reminders));
        }

        if ($row instanceof Lead && $row->exists) {
            return $this->reminders($row);
        }

        return [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reminders(Lead $lead): array
    {
        return $this->presentReminders(
            $lead->reminders()
                ->get()
                ->map(fn (LeadReminder $reminder): array => [
                    'uuid' => $reminder->uuid,
                    'kind' => $reminder->kind,
                    'date' => $reminder->remind_at?->format('Y-m-d'),
                    'type' => $reminder->follow_up_type,
                    'subject' => $reminder->subject,
                    'outcome' => $reminder->outcome,
                    'note' => $reminder->note,
                    'next_on' => $reminder->next_on?->format('Y-m-d'),
                    'remind_at' => $reminder->remind_at?->format('Y-m-d\TH:i'),
                ])
                ->all()
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function presentReminders(array $rows): array
    {
        usort($rows, function (array $left, array $right): int {
            return [($left['date'] ?? ''), ($left['uuid'] ?? '')] <=> [($right['date'] ?? ''), ($right['uuid'] ?? '')];
        });

        return array_map(function (array $row): array {
            $kind = (string) ($row['kind'] ?? 'follow_up');
            $type = trim((string) ($row['type'] ?? ''));
            $outcome = trim((string) ($row['outcome'] ?? ''));
            $date = trim((string) ($row['date'] ?? ''));
            $remindAt = trim((string) ($row['remind_at'] ?? ''));

            if ($date === '' && $remindAt !== '') {
                $date = substr($remindAt, 0, 10);
            }

            return [
                'uuid' => $row['uuid'] ?? null,
                'kind' => $kind,
                'kind_label' => LeadReminder::KINDS[$kind] ?? $kind,
                'date' => $date,
                'type' => $type !== '' ? $type : null,
                'type_label' => LeadReminder::TYPES[$type] ?? (LeadReminder::KINDS[$kind] ?? $kind),
                'subject' => ($row['subject'] ?? null) !== '' ? ($row['subject'] ?? null) : null,
                'outcome' => $outcome !== '' ? $outcome : null,
                'outcome_label' => LeadReminder::OUTCOMES[$outcome] ?? null,
                'note' => ($row['note'] ?? null) !== '' ? ($row['note'] ?? null) : null,
                'next_on' => trim((string) ($row['next_on'] ?? '')) !== '' ? $row['next_on'] : null,
                'remind_at' => $remindAt !== '' ? $remindAt : ($date !== '' ? $date.'T00:00' : null),
            ];
        }, array_values($rows));
    }

    /**
     * @return list<array{date: string, kind: string, type: string, subject: string, outcome: string, note: string, next_on: string}>
     */
    private function formReminders(object $row): array
    {
        return array_map(fn (array $item): array => [
            'date' => (string) ($item['date'] ?? ''),
            'kind' => (string) ($item['kind'] ?? 'follow_up'),
            'type' => (string) ($item['type'] ?? ''),
            'subject' => (string) ($item['subject'] ?? ''),
            'outcome' => (string) ($item['outcome'] ?? ''),
            'note' => (string) ($item['note'] ?? ''),
            'next_on' => (string) ($item['next_on'] ?? ''),
        ], $this->remindersFrom($row));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function followUpRow(array $data, ?int $userId): array
    {
        $text = function (string $key) use ($data): ?string {
            $value = trim((string) ($data[$key] ?? ''));

            return $value === '' ? null : $value;
        };

        return [
            'user_id' => $userId,
            'kind' => array_key_exists((string) ($data['kind'] ?? ''), LeadReminder::KINDS) ? $data['kind'] : 'follow_up',
            'follow_up_type' => $text('type'),
            'subject' => $text('subject'),
            'outcome' => $text('outcome'),
            'note' => $text('note'),
            'remind_at' => $data['date'],
            'next_on' => $text('next_on'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     */
    private function syncFollowUps(Lead $lead, ?array $rows, ?int $userId): void
    {
        if ($rows === null) {
            return;
        }

        $lead->reminders()->delete();

        foreach (array_values($rows) as $row) {
            $lead->reminders()->create($this->followUpRow($row, $userId));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mailDraft(User $user, Lead $lead, string $kind, ?EmailTemplate $chosen = null): array
    {
        $form = LeadViews::available() ? LeadForm::query()->whereKey($lead->id)->first() : null;
        $lead->loadMissing(['contractor', 'contractorContact', 'project', 'sender', 'details', 'introductionSender']);
        $contact = trim((string) ($form->contact_name ?? $lead->contractorContact?->name ?? ''));
        $nameParts = preg_split('/\s+/', $contact) ?: [];
        $firstName = trim((string) ($nameParts[0] ?? ''));
        $lastName = trim(implode(' ', array_slice($nameParts, 1)));
        $company = trim((string) ($form->company_name ?? $lead->contractor?->name ?? ''));
        $email = trim((string) ($form->email ?? $lead->contractorContact?->email ?? ''));
        $phone = trim((string) ($form->phone ?? $lead->contractorContact?->phone_number ?? ''));
        $job = trim((string) (($form->job_name ?? $lead->job_name) ?? ''));
        $city = trim((string) (($form->city ?? $lead->city) ?? ''));
        $project = $lead->project;
        $address = collect([
            $project?->site_address_line_1,
            $project?->site_address_line_2,
            $project?->site_city,
            $project?->site_state,
            $project?->site_postal_code,
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
        $renderer = app(EmailTemplateRenderer::class);
        $category = $kind === 'introduction' ? 'Introduction email' : 'Follow up email';
        $template = $chosen ?? ($kind === 'template' ? null : $this->mailTemplate($user, $lead, $kind));

        if ($kind === 'template' && ! $template instanceof EmailTemplate) {
            abort(404);
        }
        $projectName = trim((string) ($project?->name ?? $job));
        $projectNumber = trim((string) ($project?->project_number ?? ''));
        $projectLocation = $address !== '' ? $address : $city;
        $values = array_merge($renderer->senderValues($user), [
            'contact_first_name' => $firstName,
            'contact_last_name' => $lastName,
            'contact_email' => $email,
            'contact_phone' => $phone,
            'lead_contact_name' => $contact,
            'lead_company' => $company,
            'lead_job_name' => $job,
            'lead_city' => $city,
            'lead_email' => $email,
            'recipient_name' => $contact,
            'job_name' => $job,
            'job_customer' => $company,
            'project_name' => $projectName,
            'project_number' => $projectNumber,
            'project_address' => $projectLocation,
        ]);
        $letterTokens = $this->letterTokens($user, $lead, $values);
        $referrerName = '';

        $sentBlock = '';

        if ($kind === 'introduction' || $kind === 'follow_up') {
            $introductionTokens = IntroductionEmailLayout::tokens([
                'recipient_first_name' => $firstName,
                'recipient_email' => $email,
                'referrer_name' => $this->referrerName($lead),
                'project_name' => $projectName,
                'project_number' => $projectNumber,
                'location' => $projectLocation,
                'scope_type' => $this->leadScope($lead),
                'pricing_return_date' => $this->leadPricingDate($lead),
                'sender_name' => $this->personName($user, $values),
                'sender_phone' => trim((string) ($values['user_phone'] ?? '')),
                'sender_email' => trim((string) ($values['user_email'] ?? '')),
                'company_name' => trim((string) ($values['company_name'] ?? '')),
            ]);
            $referrerName = $introductionTokens['referrer_name'];
            $letterTokens = array_merge($letterTokens, $introductionTokens);
        }

        if ($kind === 'follow_up') {
            $sentBlock = IntroductionEmailLayout::introductionSentBlock(
                $lead->introduction_sent_at,
                $lead->introductionSender?->name,
            );
        }

        $approvedBlock = '';

        if ($kind === 'introduction' || $kind === 'follow_up') {
            $approvedBlock = IntroductionEmailLayout::approvedRequestBlock(
                $form !== null
                    ? collect(LeadViews::json($form->request_items))
                        ->where('status', LeadRequestItem::APPROVED)
                        ->pluck('term')
                        ->all()
                    : $lead->requestItems()
                        ->where('status', LeadRequestItem::APPROVED)
                        ->orderBy('position')
                        ->orderBy('id')
                        ->pluck('term')
                        ->all(),
            );
        }

        if ($template instanceof EmailTemplate) {
            $rendered = $renderer->render($template, $values);
            $subject = $this->fillExtraTokens((string) $rendered['subject'], $letterTokens, false);
            $body = $renderer->toHtml($this->fillExtraTokens((string) $rendered['body'], $letterTokens, true));
            $templateName = (string) $template->name;
        } elseif ($kind === 'introduction' || $kind === 'follow_up') {
            $layoutSubject = $kind === 'introduction' ? IntroductionEmailLayout::subject() : IntroductionEmailLayout::followUpSubject();
            $layoutHtml = $kind === 'introduction' ? IntroductionEmailLayout::html() : IntroductionEmailLayout::followUpHtml();
            $subject = $this->fillExtraTokens($layoutSubject, $letterTokens, false);
            $body = $renderer->toHtml($this->fillExtraTokens($layoutHtml, $letterTokens, true));
            $templateName = $category;
        } else {
            abort(404);
        }

        $companyName = trim((string) ($values['company_name'] ?? ''));
        $companyName = $companyName !== '' ? $companyName : 'Gateway Door Systems LLC';
        $subject = $this->companySubject($this->useCompanyName($subject, $companyName, false), $companyName);
        $body = $this->useCompanyName($body, $companyName, true);
        $body = $this->withContactLastName($body, $template ?? null, $firstName, $lastName);

        $body = str_replace('{{introduction_sent_block}}', $sentBlock, $body);
        $body = IntroductionEmailLayout::placeApprovedRequest($body, $approvedBlock);
        $body = IntroductionEmailLayout::withoutIntroductionSentPlaceholder($body);

        if ($kind === 'introduction' || $kind === 'follow_up') {
            $body = IntroductionEmailLayout::finish($body, $referrerName);
        }

        $mail = $this->outgoingMail([
            'email' => $email,
            'email_cc' => $form->email_cc ?? $lead->email_cc,
        ], $form !== null
            ? $this->detailsFromView($form)
            : $lead->details->map(fn (LeadDetail $detail): array => [
                'label' => $detail->label,
                'value' => $detail->value,
            ])->all());
        $sent = match ($kind) {
            'introduction' => $lead->introduction_sent_at,
            'follow_up' => $lead->follow_up_sent_at,
            default => null,
        };

        return [
            'kind' => $kind,
            'from' => $this->mailFrom($user, $values),
            'to' => $mail['mailTo'],
            'cc' => $mail['mailCc'],
            'subject' => $subject,
            'body' => $body,
            'template_name' => $templateName,
            'sent_at' => $this->sentAt($sent),
            'customer' => [
                'contact' => $contact,
                'company' => $company,
                'email' => $email,
                'phone' => $phone,
                'job' => $job,
                'city' => $city,
                'project' => trim((string) ($project?->name ?? '')),
                'project_number' => trim((string) ($project?->project_number ?? '')),
            ],
        ];
    }

    private function mailTemplate(User $user, Lead $lead, string $kind): ?EmailTemplate
    {
        $savedId = $kind === 'introduction' ? $lead->introduction_template_id : $lead->follow_up_template_id;

        if ($savedId) {
            $saved = EmailTemplate::query()->availableTo($user)->whereKey($savedId)->first();

            if ($saved instanceof EmailTemplate) {
                return $saved;
            }
        }

        $templates = EmailTemplate::query()->availableTo($user)->orderBy('name')->get();
        $needle = $kind === 'introduction' ? 'introduction' : 'follow';
        $named = $templates->first(fn (EmailTemplate $template): bool => str_contains(mb_strtolower((string) $template->name), $needle));

        if ($named instanceof EmailTemplate) {
            return $named;
        }

        return $templates->first(fn (EmailTemplate $template): bool => str_contains(mb_strtolower((string) $template->category), $needle));
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function letterTokens(User $user, Lead $lead, array $values): array
    {
        $location = trim((string) ($values['project_address'] ?? ''));
        $job = trim((string) ($values['lead_job_name'] ?? ''));

        return array_filter([
            'sender_name' => $this->personName($user, $values),
            'sender_email' => trim((string) ($values['user_email'] ?? '')),
            'sender_phone' => trim((string) ($values['user_phone'] ?? '')),
            'referral_source' => $this->referrerName($lead),
            'project_location' => $location,
            'door_type_summary' => $job,
            'opening_summary' => $job,
        ], fn (string $value): bool => $value !== '');
    }

    private function referrerName(Lead $lead): string
    {
        $person = trim((string) ($lead->referred_by ?? ''));
        $source = trim((string) ($lead->sender?->name ?? ''));
        $person = $this->usableLetterValue($person);
        $source = $this->usableLetterValue($source);

        if ($person !== '' && $source !== '' && strcasecmp($person, $source) !== 0) {
            return $person.' at '.$source;
        }

        return $person !== '' ? $person : $source;
    }

    private function leadScope(Lead $lead): string
    {
        $project = $lead->project;

        if ($project === null) {
            return '';
        }

        $project->loadMissing('scopes');

        return $project->scopes
            ->map(fn (mixed $scope): string => trim(Project::serviceTypeLabel((string) $scope->scope_type)))
            ->filter()
            ->unique()
            ->implode(', ');
    }

    private function leadPricingDate(Lead $lead): string
    {
        $details = LeadViews::available()
            ? LeadViews::json(LeadForm::query()->whereKey($lead->id)->value('details'))
            : $lead->details->map(fn (LeadDetail $detail): array => [
                'label' => $detail->label,
                'value' => $detail->value,
            ])->all();

        foreach ($details as $detail) {
            $label = strtolower(trim((string) ($detail['label'] ?? '')));

            if (preg_match('/pricing|bid due|return date|due date/', $label) !== 1) {
                continue;
            }

            return trim((string) ($detail['value'] ?? ''));
        }

        return '';
    }

    private function usableLetterValue(string $value): string
    {
        $value = trim($value);

        if ($value === '' || in_array(strtolower($value), ['tbd', 'n/a', 'na', 'none', '-', '—'], true)) {
            return '';
        }

        return $value;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function mailFrom(User $user, array $values): string
    {
        $person = $this->personName($user, $values);
        $company = trim((string) ($values['company_name'] ?? ''));

        return collect([$person, $company])->filter()->implode(' - ');
    }

    /**
     * @param  array<string, string>  $values
     */
    private function personName(User $user, array $values): string
    {
        $user->loadMissing('employee');
        $first = trim((string) ($user->employee?->first_name ?? ''));
        $last = trim((string) ($user->employee?->last_name ?? ''));
        $person = trim((string) ($values['current_user_name'] ?? $user->name));

        if ($last !== '' && ! str_contains(mb_strtolower($person), mb_strtolower($last))) {
            $person = trim(($first !== '' ? $first : $person).' '.$last);
        } elseif ($first !== '' && $last !== '') {
            $person = trim($first.' '.$last);
        }

        return $person;
    }

    private function withContactLastName(string $body, ?EmailTemplate $template, string $firstName, string $lastName): string
    {
        if ($template === null || $firstName === '' || $lastName === '') {
            return $body;
        }

        $source = (string) $template->body;

        if (! str_contains($source, '{{contact_first_name}}') || str_contains($source, '{{contact_last_name}}')) {
            return $body;
        }

        return preg_replace('/'.preg_quote(e($firstName), '/').'/', e($firstName.' '.$lastName), $body, 1) ?? $body;
    }

    private function companySubject(string $subject, string $company): string
    {
        $subject = trim($subject);
        $company = trim($company);
        $prefix = $company.' - ';

        if ($company === '' || $subject === '' || str_starts_with(mb_strtolower($subject), mb_strtolower($prefix))) {
            return $subject;
        }

        return $prefix.$subject;
    }

    private function useCompanyName(string $text, string $companyName, bool $escape): string
    {
        $replacement = $escape ? e($companyName) : $companyName;
        $marker = "\x1Ecompany\x1E";
        $text = str_ireplace('Gateway Door Systems LLC', $marker, $text);
        $text = str_ireplace('Gateway Door Systems', $marker, $text);

        return str_replace($marker, $replacement, $text);
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private function fillExtraTokens(string $text, array $tokens, bool $escape): string
    {
        foreach ($tokens as $key => $value) {
            $text = str_replace('{{'.$key.'}}', $escape ? e($value) : $value, $text);
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $lead
     * @param  list<array<string, mixed>>  $details
     * @return array{mailTo: string, mailCc: string}
     */
    private function outgoingMail(array $lead, array $details): array
    {
        $to = trim((string) ($lead['email'] ?? ''));
        $copies = [];
        $seen = [];
        $add = function (?string $value) use (&$copies, &$seen, $to): void {
            foreach ($this->mailAddresses($value) as $address) {
                if (isset($seen[$address])) {
                    continue;
                }

                if ($to !== '' && str_contains(mb_strtolower($to), $address)) {
                    continue;
                }

                $seen[$address] = true;
                $copies[] = $address;
            }
        };

        $add(isset($lead['email_cc']) ? (string) $lead['email_cc'] : null);

        foreach ($details as $detail) {
            $label = (string) ($detail['label'] ?? '');
            $value = trim((string) ($detail['value'] ?? ''));

            if (LeadDetail::isEmailLabel($label) || filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $add($value);
            }
        }

        if ($to === '' && $copies !== []) {
            $to = array_shift($copies);
        }

        return [
            'mailTo' => $to,
            'mailCc' => implode(', ', $copies),
        ];
    }

    /**
     * @return list<string>
     */
    private function mailAddresses(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value, $matches);

        return array_values(array_unique(array_map(fn (string $address): string => mb_strtolower($address), $matches[0] ?? [])));
    }

    /**
     * @return array{emailTemplates: list<array{id: int, uuid: string, name: string, subject: string, category: string, body: string}>, emailCategories: list<array{id: string, name: string}>}
     */
    private function emailLibrary(Request $request): array
    {
        $user = $request->user();
        $renderer = app(EmailTemplateRenderer::class);
        $categories = collect(['Introduction email', 'Follow up email'])
            ->merge($user instanceof User ? EmailTemplate::categoryChoices() : [])
            ->map(fn (mixed $category): string => trim((string) $category))
            ->filter()
            ->unique()
            ->values();

        return [
            'emailTemplates' => $user instanceof User
                ? EmailTemplate::query()
                    ->availableTo($user)
                    ->orderBy('category')
                    ->orderBy('name')
                    ->get(['id', 'uuid', 'name', 'subject', 'category', 'body'])
                    ->map(fn (EmailTemplate $template): array => [
                        'id' => $template->id,
                        'uuid' => $template->uuid,
                        'name' => $template->name,
                        'subject' => (string) $template->subject,
                        'category' => (string) ($template->category ?: 'Introduction email'),
                        'body' => $renderer->toHtml((string) $template->body),
                    ])
                    ->all()
                : [],
            'emailCategories' => $categories
                ->map(fn (string $category): array => ['id' => $category, 'name' => $category])
                ->all(),
        ];
    }

    private function senders(): array
    {
        return LeadSender::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (LeadSender $sender): array => [
                'id' => $sender->id,
                'name' => $sender->name,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, role: string, contact_name: ?string, email: ?string, phone_number: ?string}>
     */
    private function contractors(): array
    {
        if (LeadViews::available()) {
            return DB::table('lead_contractor_choices')
                ->orderBy('name')
                ->get()
                ->map(fn (object $contractor): array => [
                    'id' => (int) $contractor->id,
                    'name' => $contractor->name,
                    'role' => $contractor->role ?: Contractor::ROLE_CONTRACTOR,
                    'contact_name' => $contractor->contact_name,
                    'email' => $contractor->email,
                    'phone_number' => $contractor->phone_number,
                ])
                ->all();
        }

        return Contractor::query()
            ->with(['contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id')])
            ->orderBy('name')
            ->get()
            ->map(function (Contractor $contractor): array {
                $contact = $contractor->contacts->first();

                return [
                    'id' => $contractor->id,
                    'name' => $contractor->name,
                    'role' => $contractor->role ?: Contractor::ROLE_CONTRACTOR,
                    'contact_name' => $contact?->name,
                    'email' => $contact?->email,
                    'phone_number' => $contact?->phone_number,
                ];
            })
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function partyRoles(): array
    {
        return [
            ['value' => Contractor::ROLE_CONTRACTOR, 'label' => 'Contractor'],
            ['value' => Contractor::ROLE_SUBCONTRACTOR, 'label' => 'Subcontractor'],
        ];
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function projects(): array
    {
        $rows = LeadViews::available()
            ? DB::table('lead_project_choices')->orderBy('name')->get()
            : Project::query()->orderBy('name')->get(['id', 'name', 'project_number']);

        return $rows->map(function (object $project): array {
            return [
                'id' => (int) $project->id,
                'label' => trim(implode(' · ', array_filter([
                    $project->project_number,
                    $project->name,
                ]))),
            ];
        })->all();
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    private function choices(array $map): array
    {
        $choices = [];

        foreach ($map as $value => $label) {
            $choices[] = ['value' => $value, 'label' => $label];
        }

        return $choices;
    }

    private function day(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return substr((string) $value, 0, 10);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(string): ?string  $text
     * @return array<string, mixed>
     */
    private function arrival(array $data, callable $text): array
    {
        $source = (string) ($data['source'] ?? '');

        return [
            'arrival_phone' => $source === 'phone' ? $text('arrival_phone') : null,
            'email_from' => $source === 'email' ? $text('email_from') : null,
            'email_sent_at' => $source === 'email' ? $text('email_sent_at') : null,
            'email_to' => $source === 'email' ? $text('email_to') : null,
            'email_cc' => $source === 'email' ? $text('email_cc') : null,
            'email_subject' => $source === 'email' ? $text('email_subject') : null,
            'arrival_website' => $source === 'website' ? $text('arrival_website') : null,
            'referred_by' => $source === 'referral' ? $text('referred_by') : null,
            'arrival_detail' => $source === 'other' ? $text('arrival_detail') : null,
        ];
    }

    private function sentAt(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d\TH:i');
        }

        $raw = str_replace(' ', 'T', (string) $value);

        return substr($raw, 0, 16);
    }
}
