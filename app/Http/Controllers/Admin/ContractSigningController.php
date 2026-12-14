<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ContractSigningMail;
use App\Models\ClientPaymentTerm;
use App\Models\Company;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\ContractSigning;
use App\Models\ProjectContract;
use App\Models\ProjectControl;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\BidApplicationText;
use App\Support\ContractSigningViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ContractSigningController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('Admin/ContractSignings/Index', [
            'filters' => ['search' => $search],
            'signings' => $this->listing($search),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/ContractSignings/Form', [
            'signing' => null,
            'jobs' => $this->jobs(),
            'defaultConditions' => ContractSigning::DEFAULT_CONDITIONS,
            ...$this->emailLibrary($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $job = $this->awardedJob((int) $data['project_control_id']);

        $signing = ContractSigning::query()->create([
            'project_control_id' => $job->id,
            'user_id' => $request->user()?->id,
            'recipient_name' => trim($data['recipient_name']),
            'recipient_email' => trim($data['recipient_email']),
            'title' => trim($data['title']),
            'email_template_id' => $data['email_template_id'] ?? null,
            'email_subject' => $this->emailSubject($data),
            'email_body' => $this->emailBody($data),
            'conditions' => trim($data['conditions']),
            'payment_terms' => $this->terms($data['payment_terms']),
            'status' => 'draft',
        ]);

        if ($request->boolean('send')) {
            return $this->deliverOrWarn($signing, 'Contract saved, but the email could not be sent.');
        }

        return redirect()
            ->route('admin.contract-signings.show', $signing)
            ->with('success', 'Contract saved.');
    }

    public function show(ContractSigning $signing): Response
    {
        $signing->load('job:id,job_code,name,customer,award_status,project_id');

        return Inertia::render('Admin/ContractSignings/Show', [
            'signing' => $this->payload($signing, true),
        ]);
    }

    public function edit(Request $request, ContractSigning $signing): Response
    {
        $this->guardOpen($signing);

        return Inertia::render('Admin/ContractSignings/Form', [
            'signing' => $this->payload($signing, false),
            'jobs' => $this->jobs(),
            'defaultConditions' => ContractSigning::DEFAULT_CONDITIONS,
            ...$this->emailLibrary($request),
        ]);
    }

    public function update(Request $request, ContractSigning $signing): RedirectResponse
    {
        $this->guardOpen($signing);
        $data = $this->validated($request);
        $job = $this->awardedJob((int) $data['project_control_id']);

        $signing->update([
            'project_control_id' => $job->id,
            'recipient_name' => trim($data['recipient_name']),
            'recipient_email' => trim($data['recipient_email']),
            'title' => trim($data['title']),
            'email_template_id' => $data['email_template_id'] ?? null,
            'email_subject' => $this->emailSubject($data),
            'email_body' => $this->emailBody($data),
            'conditions' => trim($data['conditions']),
            'payment_terms' => $this->terms($data['payment_terms']),
        ]);

        if ($request->boolean('send')) {
            return $this->deliverOrWarn($signing, 'Contract updated, but the email could not be sent.');
        }

        return redirect()
            ->route('admin.contract-signings.show', $signing)
            ->with('success', 'Contract updated.');
    }

    public function send(ContractSigning $signing): RedirectResponse
    {
        $this->guardOpen($signing);
        $this->awardedJob((int) $signing->project_control_id);

        return $this->deliverOrWarn($signing, 'The contract email could not be sent.');
    }

    public function destroy(ContractSigning $signing): RedirectResponse
    {
        if ($signing->status === 'signed') {
            throw ValidationException::withMessages([
                'signing' => 'A signed contract stays on file.',
            ]);
        }

        $signing->delete();

        return redirect()
            ->route('admin.contract-signings.index')
            ->with('success', 'Contract removed.');
    }

    public function sign(Request $request, ContractSigning $signing): Response
    {
        $signing->load('job:id,job_code,name,customer');

        return Inertia::render('ContractSigning/Sign', [
            'company' => $this->companyName(),
            'signing' => $this->publicPayload($signing),
            'submitUrl' => URL::temporarySignedRoute('contract-signature.store', now()->addDays(30), $signing),
        ]);
    }

    public function storeSignature(Request $request, ContractSigning $signing): RedirectResponse
    {
        if ($signing->status === 'signed') {
            return redirect()->to(URL::temporarySignedRoute('contract-signature.show', now()->addDays(30), $signing));
        }

        if ($signing->status !== 'sent') {
            abort(404);
        }

        $data = $request->validate([
            'signer_name' => ['required', 'string', 'max:255'],
            'signature' => ['required', 'string', 'starts_with:data:image/png;base64,', 'max:500000'],
        ]);

        $signing->update([
            'status' => 'signed',
            'signed_at' => now(),
            'signer_name' => trim($data['signer_name']),
            'signature' => $data['signature'],
        ]);
        $this->publishContract($signing);

        return redirect()->to(URL::temporarySignedRoute('contract-signature.show', now()->addDays(30), $signing));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'project_control_id' => ['required', 'integer', 'exists:project_controls,id'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_email' => ['required', 'email', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'conditions' => ['required', 'string', 'max:20000'],
            'payment_terms' => ['required', 'array', 'min:1', 'max:24'],
            'payment_terms.*.label' => ['required', 'string', 'max:255'],
            'payment_terms.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'payment_terms.*.due_on' => ['required', 'date'],
            'payment_terms.*.automatic' => ['required', 'boolean'],
            'email_template_id' => ['nullable', 'integer', 'exists:contact_directory_email_templates,id'],
            'email_subject' => ['nullable', 'string', 'max:255'],
            'email_body' => ['nullable', 'string', 'max:50000'],
            'send' => ['sometimes', 'boolean'],
        ]);
    }

    private function awardedJob(int $id): ProjectControl
    {
        $job = ProjectControl::query()->awarded()->whereKey($id)->first();

        if (! $job) {
            throw ValidationException::withMessages([
                'project_control_id' => 'Choose an awarded job.',
            ]);
        }

        return $job;
    }

    private function guardOpen(ContractSigning $signing): void
    {
        if ($signing->status === 'signed') {
            throw ValidationException::withMessages([
                'signing' => 'A signed contract cannot be changed.',
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{label: string, amount: string, due_on: string, automatic: bool}>
     */
    private function terms(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'label' => trim((string) $row['label']),
            'amount' => number_format((float) $row['amount'], 2, '.', ''),
            'due_on' => (string) $row['due_on'],
            'automatic' => (bool) $row['automatic'],
        ], $rows);
    }

    private function deliverOrWarn(ContractSigning $signing, string $failure): RedirectResponse
    {
        try {
            $this->deliver($signing);
        } catch (ValidationException) {
            return redirect()
                ->route('admin.contract-signings.show', $signing)
                ->with('error', $failure);
        }

        return redirect()
            ->route('admin.contract-signings.show', $signing)
            ->with('success', 'Contract sent for signature.');
    }

    private function deliver(ContractSigning $signing): void
    {
        $url = URL::temporarySignedRoute('contract-signature.show', now()->addDays(30), $signing);
        $message = $this->renderedEmail($signing, $url);

        try {
            Mail::to($signing->recipient_email)->send(
                (new ContractSigningMail($message['subject'], $message['body']))
                    ->withSymfonyMessage(function (\Symfony\Component\Mime\Email $email) use ($signing): void {
                        $email->getHeaders()->addTextHeader('X-Gateway-Audit-Model', $signing::class);
                        $email->getHeaders()->addTextHeader('X-Gateway-Audit-Id', (string) $signing->getKey());
                        $email->getHeaders()->addTextHeader('X-Gateway-Audit-Template', 'contract-signing');
                    }),
            );
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'recipient_email' => 'The contract email could not be sent.',
            ]);
        }

        $signing->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    private function publishContract(ContractSigning $signing): void
    {
        $job = $signing->job()->with('project')->first();
        $project = $job?->project;

        if (! $project?->client_company_id || $signing->project_contract_id) {
            return;
        }

        $contract = ProjectContract::query()->create([
            'project_id' => $project->id,
            'user_id' => $signing->user_id,
            'title' => $signing->title,
            'status' => 'signed',
            'signed_on' => now()->toDateString(),
            'notes' => 'Signed by '.($signing->signer_name ?: $signing->recipient_name).'.',
        ]);

        foreach ($signing->payment_terms ?? [] as $term) {
            ClientPaymentTerm::query()->create([
                'client_company_id' => $project->client_company_id,
                'project_contract_id' => $contract->id,
                'user_id' => $signing->user_id,
                'label' => $term['label'],
                'amount' => $term['amount'],
                'due_on' => $term['due_on'],
                'automatic' => (bool) ($term['automatic'] ?? false),
                'status' => 'scheduled',
            ]);
        }

        $signing->update(['project_contract_id' => $contract->id]);
    }

    public function storeEmailTemplate(Request $request): RedirectResponse
    {
        EmailTemplate::query()->create([
            ...$this->emailTemplateInput($request),
            'owner_id' => $request->user()->id,
            'visibility' => 'organization',
            'is_active' => true,
        ]);

        return back()->with('success', 'Email template saved.');
    }

    public function updateEmailTemplate(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $this->authorizeEmailTemplate($request, $emailTemplate);
        $emailTemplate->update($this->emailTemplateInput($request));

        return back()->with('success', 'Email template saved.');
    }

    public function destroyEmailTemplate(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $this->authorizeEmailTemplate($request, $emailTemplate);
        $emailTemplate->delete();

        return back()->with('success', 'Email template removed.');
    }

    public function importEmailTemplate(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file?->getClientOriginalExtension());

        if ($file === null || ! BidApplicationText::allowsImportExtension($extension)) {
            throw ValidationException::withMessages([
                'file' => 'Load a text file or a PDF.',
            ]);
        }

        return back()->with('imported_contract_email', BidApplicationText::fromUploadedFile($file));
    }

    /**
     * @return array{name: string, category: string, subject: string, body: string}
     */
    private function emailTemplateInput(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:50000'],
        ]);
        $renderer = app(EmailTemplateRenderer::class);

        return [
            'name' => trim($data['name']),
            'category' => trim($data['category']),
            'subject' => trim((string) ($data['subject'] ?? '')) ?: trim($data['name']),
            'body' => $renderer->sanitize($data['body']),
        ];
    }

    private function authorizeEmailTemplate(Request $request, EmailTemplate $template): void
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && ($template->owner_id === $user->id || $template->visibility !== 'private'),
            403,
        );
    }

    /**
     * @return array{emailTemplates: list<array{id: int, uuid: string, name: string, subject: string, category: string, body: string}>, emailCategories: list<array{id: string, name: string}>}
     */
    private function emailLibrary(Request $request): array
    {
        $user = $request->user();
        $renderer = app(EmailTemplateRenderer::class);
        $categories = collect(['Contract signing'])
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
                        'category' => (string) ($template->category ?: 'Contract signing'),
                        'body' => $renderer->toHtml((string) $template->body),
                    ])
                    ->all()
                : [],
            'emailCategories' => $categories
                ->map(fn (string $category): array => ['id' => $category, 'name' => $category])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function emailSubject(array $data): string
    {
        $subject = trim((string) ($data['email_subject'] ?? ''));

        return $subject !== '' ? $subject : ContractSigning::DEFAULT_EMAIL_SUBJECT;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function emailBody(array $data): string
    {
        $body = trim((string) ($data['email_body'] ?? ''));
        $renderer = app(EmailTemplateRenderer::class);

        return $renderer->sanitize($body !== '' ? $body : ContractSigning::DEFAULT_EMAIL_BODY);
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function renderedEmail(ContractSigning $signing, string $url): array
    {
        $signing->loadMissing('job.project');
        $job = $signing->job;
        $renderer = app(EmailTemplateRenderer::class);
        $template = new EmailTemplate([
            'subject' => $signing->email_subject ?: ContractSigning::DEFAULT_EMAIL_SUBJECT,
            'body' => $signing->email_body ?: ContractSigning::DEFAULT_EMAIL_BODY,
        ]);
        $rendered = $renderer->render($template, [
            'recipient_name' => $signing->recipient_name,
            'contract_title' => $signing->title,
            'contract_link' => $url,
            'job_name' => (string) ($job?->name ?? ''),
            'job_code' => (string) ($job?->job_code ?? ''),
            'job_customer' => (string) ($job?->customer ?? ''),
            'company_name' => $this->companyName(),
            'project_name' => (string) ($job?->project?->name ?? $job?->name ?? ''),
            'project_number' => (string) ($job?->project?->project_number ?? ''),
            'current_user_name' => (string) ($signing->user?->name ?? ''),
        ]);
        $body = $renderer->sanitize($rendered['body']);

        if (! str_contains($body, '/contract-signature/')) {
            $body .= '<p><a href="'.e($url).'">Open the contract</a></p>';
        }

        $subject = trim($rendered['subject']);

        return [
            'subject' => $subject !== '' ? $subject : 'Contract to sign: '.$signing->title,
            'body' => $body,
        ];
    }

    private function companyName(): string
    {
        $company = Company::query()->orderBy('id')->first();
        $legal = trim((string) ($company?->legal_name ?? ''));
        $name = trim((string) ($company?->name ?? ''));

        return $legal !== '' ? $legal : ($name !== '' ? $name : 'Gateway Door Systems LLC');
    }

    /**
     * @return list<array{value: string, label: string, name: string, customer: string, payable: bool, deposit: ?string, balance: ?string}>
     */
    private function jobs(): array
    {
        return ProjectControl::query()
            ->awarded()
            ->with('project:id,client_company_id')
            ->orderBy('name')
            ->get(['id', 'job_code', 'name', 'customer', 'current_value', 'deposit_percent', 'project_id'])
            ->map(function (ProjectControl $job): array {
                $deposit = $job->depositDue();
                $value = $job->currentValue();
                $balance = $deposit !== null ? round($value - $deposit, 2) : null;

                return [
                    'value' => (string) $job->id,
                    'name' => $job->name,
                    'label' => trim($job->job_code.' · '.$job->name.($job->customer ? ' · '.$job->customer : '')),
                    'customer' => (string) ($job->customer ?? ''),
                    'payable' => (bool) $job->project?->client_company_id,
                    'deposit' => $deposit !== null && $deposit > 0 ? number_format($deposit, 2, '.', '') : null,
                    'balance' => $balance !== null && $balance > 0 ? number_format($balance, 2, '.', '') : null,
                ];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ContractSigning $signing, bool $withSignature): array
    {
        $job = $signing->job;

        return [
            'uuid' => $signing->uuid,
            'project_control_id' => (string) $signing->project_control_id,
            'title' => $signing->title,
            'email_template_id' => $signing->email_template_id ? (string) $signing->email_template_id : '',
            'email_subject' => $signing->email_subject ?: ContractSigning::DEFAULT_EMAIL_SUBJECT,
            'email_body' => $signing->email_body ?: ContractSigning::DEFAULT_EMAIL_BODY,
            'recipient_name' => $signing->recipient_name,
            'recipient_email' => $signing->recipient_email,
            'conditions' => $signing->conditions,
            'payment_terms' => $signing->payment_terms ?? [],
            'status' => $signing->status,
            'status_label' => ContractSigning::STATUSES[$signing->status] ?? $signing->status,
            'job_label' => $job ? trim($job->job_code.' · '.$job->name) : '',
            'customer' => $job?->customer,
            'sent_at' => $signing->sent_at?->format('M j, Y g:i A'),
            'signed_at' => $signing->signed_at?->format('M j, Y g:i A'),
            'signer_name' => $signing->signer_name,
            'signature' => $withSignature ? $signing->signature : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function publicPayload(ContractSigning $signing): array
    {
        $payload = $this->payload($signing, true);
        unset($payload['recipient_email'], $payload['project_control_id']);

        return $payload;
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, mixed>
     */
    private function listing(string $search)
    {
        $map = fn (object $row): array => [
            'uuid' => $row->uuid,
            'title' => $row->title,
            'recipient_name' => $row->recipient_name,
            'recipient_email' => $row->recipient_email,
            'status' => $row->status,
            'status_label' => ContractSigning::STATUSES[$row->status] ?? $row->status,
            'job_code' => $row->job_code,
            'job_name' => $row->job_name,
            'customer' => $row->customer,
            'sent_at' => $row->sent_at,
            'signed_at' => $row->signed_at,
        ];

        if (ContractSigningViews::available()) {
            $query = DB::table('contract_signing_listing');

            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('title', 'like', $like)
                        ->orWhere('recipient_name', 'like', $like)
                        ->orWhere('recipient_email', 'like', $like)
                        ->orWhere('job_code', 'like', $like)
                        ->orWhere('job_name', 'like', $like)
                        ->orWhere('customer', 'like', $like);
                });
            }

            return $query->orderByDesc('id')->paginate(15)->withQueryString()->through($map);
        }

        return ContractSigning::query()
            ->with('job:id,job_code,name,customer')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('title', 'like', '%'.$search.'%')
                        ->orWhere('recipient_name', 'like', '%'.$search.'%')
                        ->orWhere('recipient_email', 'like', '%'.$search.'%')
                        ->orWhereHas('job', function ($job) use ($search): void {
                            $job->where('job_code', 'like', '%'.$search.'%')
                                ->orWhere('name', 'like', '%'.$search.'%')
                                ->orWhere('customer', 'like', '%'.$search.'%');
                        });
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ContractSigning $signing): array => [
                'uuid' => $signing->uuid,
                'title' => $signing->title,
                'recipient_name' => $signing->recipient_name,
                'recipient_email' => $signing->recipient_email,
                'status' => $signing->status,
                'status_label' => ContractSigning::STATUSES[$signing->status] ?? $signing->status,
                'job_code' => $signing->job?->job_code,
                'job_name' => $signing->job?->name,
                'customer' => $signing->job?->customer,
                'sent_at' => $signing->sent_at?->toDateTimeString(),
                'signed_at' => $signing->signed_at?->toDateTimeString(),
            ]);
    }
}
