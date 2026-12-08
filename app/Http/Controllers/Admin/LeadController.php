<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contractor;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\LeadListing;
use App\Models\LeadSender;
use App\Models\Project;
use App\Support\LeadViews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $lead = Lead::query()->create([
            'user_id' => $request->user()?->id,
            ...$this->fields($data),
        ]);

        return redirect()
            ->route('admin.leads.show', $lead)
            ->with('success', 'Lead saved.');
    }

    public function show(Lead $lead): Response
    {
        return Inertia::render('Admin/Leads/Show', [
            'lead' => $this->present($this->detail($lead), true),
        ]);
    }

    public function edit(Lead $lead): Response
    {
        return Inertia::render('Admin/Leads/Form', [
            'lead' => $this->present($this->detail($lead), true),
            'today' => now()->toDateString(),
            'sources' => $this->choices(Lead::SOURCES),
            'statuses' => $this->choices(Lead::STATUSES),
            'partyRoles' => $this->partyRoles(),
            'senders' => $this->senders(),
            'contractors' => $this->contractors(),
            'phoneTypes' => Contractor::PHONE_TYPES,
            'projects' => $this->projects(),
        ]);
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update($this->fields($this->validated($request)));

        return redirect()
            ->route('admin.leads.show', $lead)
            ->with('success', 'Lead updated.');
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        $lead->delete();

        return redirect()
            ->route('admin.leads.index')
            ->with('success', 'Lead removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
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
            'message' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
            'received_on' => ['required', 'date'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
        ]);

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
        $query = LeadViews::available()
            ? LeadListing::query()
            : Lead::query()->with([
                'user:id,name',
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
                    ->orWhere('information', 'like', $like)
                    ->orWhere('arrival_phone', 'like', $like)
                    ->orWhere('email_from', 'like', $like)
                    ->orWhere('email_to', 'like', $like)
                    ->orWhere('email_cc', 'like', $like)
                    ->orWhere('email_subject', 'like', $like)
                    ->orWhere('arrival_website', 'like', $like)
                    ->orWhere('referred_by', 'like', $like)
                    ->orWhere('arrival_detail', 'like', $like);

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
                    ->orWhere('recorded_by', 'like', $like)
                    ->orWhere('project_name', 'like', $like)
                    ->orWhere('project_number', 'like', $like);
            });
        }

        return $query
            ->orderByDesc('received_on')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (object $row): array => $this->present($row));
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
        ];

        if ($detail) {
            $payload['message'] = $row->message;
            $payload['notes'] = $row->notes;
        }

        return $payload;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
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
