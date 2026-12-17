<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\MicrosoftGraphException;
use App\Http\Controllers\Controller;
use App\Models\AddendumQuotationLink;
use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\Project;
use App\Models\Service;
use App\Models\SupplierQuotation;
use App\Models\SupplierQuotationItem;
use App\Models\SupplierQuotationOpeningLine;
use App\Models\SupplierQuotationRevision;
use App\Models\SupplierQuotationSend;
use App\Models\Takeoff;
use App\Models\TakeoffOpening;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Services\MicrosoftGraphMailService;
use App\Services\UserActivityLogger;
use App\Support\BidApplicationText;
use App\Support\MailboxComposition;
use App\Support\NdaAccess;
use App\Support\ProjectAccess;
use App\Support\SupplierQuotationOverview;
use App\Support\SupplierQuotationPdfReader;
use App\Support\TakeoffPdfScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupplierQuotationController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        if (SupplierQuotationOverview::available()) {
            return Inertia::render('Admin/SupplierQuotations/Index', [
                'filters' => ['search' => $search],
                'takeoffs' => $this->withSends(SupplierQuotationOverview::paginateTakeoffs($search)),
            ]);
        }

        $takeoffs = Takeoff::query()
            ->with([
                'project:id,name,project_number',
                'supplierQuotations' => function ($query): void {
                    $query->with([
                        'items.product:id,name',
                        'openingLines.product:id,name',
                        'openingLines.service:id,name',
                        'supplier.company:id,name',
                        'revisions',
                        'openings',
                    ])->reorder()
                        ->orderByRaw("case when quote_number is null or quote_number = '' then 1 else 0 end")
                        ->orderBy('quote_number')
                        ->orderBy('id');
                },
            ])
            ->whereHas('supplierQuotations', function ($query) use ($search): void {
                if ($search === '') {
                    return;
                }

                $query->where(function ($inner) use ($search): void {
                    $inner->where('supplier_name', 'like', '%'.$search.'%')
                        ->orWhere('quote_number', 'like', '%'.$search.'%')
                        ->orWhereHas('takeoff', function ($takeoff) use ($search): void {
                            $takeoff->where('title', 'like', '%'.$search.'%')
                                ->orWhereHas('project', function ($project) use ($search): void {
                                    $project->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('project_number', 'like', '%'.$search.'%');
                                });
                        })
                        ->orWhereHas('supplier', function ($supplier) use ($search): void {
                            $supplier->where('first_name', 'like', '%'.$search.'%')
                                ->orWhere('last_name', 'like', '%'.$search.'%')
                                ->orWhereHas('company', fn ($company) => $company->where('name', 'like', '%'.$search.'%'));
                        });
                });
            })
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString()
            ->through(function (Takeoff $takeoff): array {
                $project = $takeoff->project;
                $projectLabel = trim(($project?->project_number ? $project->project_number.' — ' : '').($project?->name ?? ''));

                return [
                    'id' => $takeoff->id,
                    'uuid' => $takeoff->uuid,
                    'title' => trim(($projectLabel !== '' ? $projectLabel.' · ' : '').($takeoff->title ?? '')) ?: 'Takeoff',
                    'quotes' => $takeoff->supplierQuotations
                        ->map(fn (SupplierQuotation $quotation): array => $this->summary($quotation))
                        ->values()
                        ->all(),
                ];
            });

        return Inertia::render('Admin/SupplierQuotations/Index', [
            'filters' => ['search' => $search],
            'takeoffs' => $this->withSends($takeoffs),
        ]);
    }

    public function create(Request $request): Response
    {
        $takeoffUuid = trim((string) $request->query('takeoff', ''));

        return Inertia::render('Admin/SupplierQuotations/Form', [
            'quotation' => null,
            'products' => $this->products(),
            'services' => $this->services(),
            'takeoffs' => $this->takeoffs(),
            'projects' => $this->projectChoices($request->user()),
            'suppliers' => $this->suppliers(),
            'companies' => $this->companies(),
            'manufacturers' => $this->manufacturers(),
            'selectedTakeoffId' => $takeoffUuid === ''
                ? null
                : Takeoff::query()->where('uuid', $takeoffUuid)->value('id'),
            'nextQuoteNumber' => SupplierQuotation::nextNumber(),
            'addendumLinks' => [],
            ...$this->emailProps($request->user()),
        ]);
    }

    public function store(Request $request, MicrosoftGraphMailService $graph): RedirectResponse
    {
        if ($request->exists('quotes')) {
            $quotation = DB::transaction(fn (): ?SupplierQuotation => $this->storeQuotes($request));

            return $this->finishQuotation($request, $quotation, $graph, 'Supplier quotations saved.');
        }

        $quotation = SupplierQuotation::query()->create($this->attributes($request, $request->user()->id));
        $this->syncItems($quotation, $this->items($request) ?? []);
        $this->syncRevisions($quotation, $this->revisions($request) ?? []);

        if ($request->exists('opening_ids')) {
            $this->syncOpenings($quotation, $this->openingIds($request, (int) $quotation->takeoff_id));
        }

        return $this->finishQuotation($request, $quotation, $graph, 'Supplier quotation saved.');
    }

    public function edit(SupplierQuotation $supplierQuotation): Response
    {
        $quotation = SupplierQuotationOverview::available()
            ? SupplierQuotationOverview::detail($supplierQuotation->uuid)
            : null;

        if ($quotation === null) {
            $supplierQuotation->load(['items.product:id,name', 'takeoff.project:id,name,project_number', 'supplier.company:id,name', 'revisions', 'openings']);
            $quotation = $this->detail($supplierQuotation);
        }

        $quotation['opening_lines'] = SupplierQuotationOpeningLine::groupedFor([$supplierQuotation->id])[$supplierQuotation->id] ?? [];
        $quotation['email_category'] = $supplierQuotation->email_category;

        return Inertia::render('Admin/SupplierQuotations/Form', [
            'quotation' => $quotation,
            'products' => $this->products(),
            'services' => $this->services(),
            'takeoffs' => $this->takeoffs(),
            'projects' => $this->projectChoices(request()->user()),
            'suppliers' => $this->suppliers($supplierQuotation->contact_id),
            'companies' => $this->companies(),
            'manufacturers' => $this->manufacturers(),
            'selectedTakeoffId' => $supplierQuotation->takeoff_id,
            'nextQuoteNumber' => SupplierQuotation::nextNumber(),
            'addendumLinks' => $this->addendumLinks($supplierQuotation),
            ...$this->emailProps(request()->user()),
        ]);
    }

    public function destroyAddendumLink(SupplierQuotation $supplierQuotation, AddendumQuotationLink $addendumQuotationLink): RedirectResponse
    {
        abort_unless($addendumQuotationLink->supplier_quotation_id === $supplierQuotation->id, 404);
        $addendumQuotationLink->delete();

        return back()->with('success', 'Addendum finding removed from this quotation.');
    }

    /**
     * @return list<array{uuid: string, kind: string, page: ?int, location: string, keyword: ?string, matched: ?string, excerpt: string, reading: ?string}>
     */
    private function addendumLinks(SupplierQuotation $quotation): array
    {
        return AddendumQuotationLink::query()
            ->where('supplier_quotation_id', $quotation->id)
            ->with('reading:id,title')
            ->latest()
            ->get()
            ->map(fn (AddendumQuotationLink $link): array => [
                'uuid' => $link->uuid,
                'kind' => $link->kind,
                'page' => $link->page,
                'location' => $link->location,
                'keyword' => $link->keyword,
                'matched' => $link->matched,
                'excerpt' => $link->excerpt,
                'reading' => $link->reading?->title,
            ])
            ->all();
    }

    public function update(Request $request, SupplierQuotation $supplierQuotation, MicrosoftGraphMailService $graph): RedirectResponse
    {
        if ($request->exists('quotes')) {
            $quotation = DB::transaction(fn (): ?SupplierQuotation => $this->updateQuotes($request, $supplierQuotation));

            return $this->finishQuotation($request, $quotation ?? $supplierQuotation, $graph, 'Supplier quotations saved.');
        }

        $attributes = $this->attributes($request, $request->user()->id, $supplierQuotation);
        unset($attributes['created_by']);
        $supplierQuotation->update($attributes);
        $items = $this->items($request);

        if ($items !== null) {
            $this->syncItems($supplierQuotation, $items);
        }

        $revisions = $this->revisions($request);

        if ($revisions !== null) {
            $this->syncRevisions($supplierQuotation, $revisions);
        }

        $openingIds = $request->exists('opening_ids')
            ? $this->openingIds($request, (int) $supplierQuotation->takeoff_id)
            : $supplierQuotation->openings()->pluck('takeoff_openings.id')->map(fn ($id): int => (int) $id)->all();

        if ($request->exists('opening_ids')) {
            $this->syncOpenings($supplierQuotation, $openingIds);
        }

        if ($request->exists('opening_lines')) {
            $this->syncOpeningLines($supplierQuotation, $this->openingLineRows($request), $openingIds);
        }

        return $this->finishQuotation($request, $supplierQuotation->fresh() ?? $supplierQuotation, $graph, 'Supplier quotation updated.');
    }

    private function finishQuotation(Request $request, ?SupplierQuotation $quotation, MicrosoftGraphMailService $graph, string $savedMessage): RedirectResponse
    {
        $this->keepEmailDraft($request);
        $this->rememberEmailCategory($request, $quotation);

        if (! $request->boolean('send_request')) {
            return redirect()
                ->route('admin.supplier-quotations.index')
                ->with('success', $savedMessage);
        }

        try {
            $this->deliverSupplierRequest($request, $graph, $quotation);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->with('success', $savedMessage);
        }

        return redirect()
            ->route('admin.supplier-quotations.index')
            ->with('success', $savedMessage.' The request was sent from your Microsoft 365 mailbox.');
    }

    private function keepEmailDraft(Request $request): void
    {
        $uuid = trim((string) $request->input('email_template', ''));
        $body = $request->input('email_body');

        if ($uuid === '' || ! is_string($body) || trim(strip_tags($body)) === '') {
            return;
        }

        $template = EmailTemplate::query()->where('uuid', $uuid)->first();

        if (! $template instanceof EmailTemplate) {
            return;
        }

        $subject = trim((string) $request->input('email_subject', ''));
        $category = trim((string) $request->input('email_category', ''));
        $template->update([
            'body' => app(EmailTemplateRenderer::class)->sanitize($body),
            'subject' => $subject !== '' ? mb_substr($subject, 0, 255) : $template->subject,
            'category' => $category !== '' ? mb_substr($category, 0, 255) : $template->category,
        ]);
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

        return [
            'name' => trim($data['name']),
            'category' => trim($data['category']),
            'subject' => trim((string) ($data['subject'] ?? '')) ?: trim($data['name']),
            'body' => app(EmailTemplateRenderer::class)->sanitize($data['body']),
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

    private function rememberEmailCategory(Request $request, ?SupplierQuotation $quotation): void
    {
        if (! $quotation instanceof SupplierQuotation || ! $request->exists('email_category')) {
            return;
        }

        $category = trim((string) $request->input('email_category', ''));
        $quotation->update([
            'email_category' => $category !== '' ? mb_substr($category, 0, 80) : null,
        ]);
    }

    public function emailSales(Request $request, SupplierQuotation $supplierQuotation, MicrosoftGraphMailService $graph): RedirectResponse
    {
        $sender = $request->user();
        abort_unless($sender instanceof User, 403);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:250000'],
            'attach_file' => ['nullable', 'boolean'],
        ]);

        $supplierQuotation->load(['takeoff.project:id,name,project_number', 'supplier.company:id,name']);
        $attachments = $request->boolean('attach_file')
            ? $this->quotationAttachment($supplierQuotation)
            : [];

        $this->deliverSalesMail(
            $sender,
            $graph,
            $supplierQuotation->takeoff?->project,
            $supplierQuotation,
            $data['subject'],
            $data['body'],
            $attachments,
        );

        return back()->with('success', 'The quotation was sent to the sales team.');
    }

    public function requestEmail(Request $request, MicrosoftGraphMailService $graph): RedirectResponse
    {
        $sender = $request->user();
        abort_unless($sender instanceof User, 403);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:250000'],
        ]);

        $project = Project::query()->findOrFail($data['project_id']);
        abort_unless(ProjectAccess::canOpen($sender, $project), 403);

        $this->deliverSalesMail($sender, $graph, $project, null, $data['subject'], $data['body'], []);

        return back()->with('success', 'The quotation request was sent to the sales team.');
    }

    public function sendRequest(Request $request, MicrosoftGraphMailService $graph): RedirectResponse
    {
        $sender = $request->user();
        abort_unless($sender instanceof User, 403);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:250000'],
            'recipients' => ['required', 'array', 'min:1'],
            'recipients.*' => ['required', 'email:filter', 'max:255'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'max:'.config('takeoffs.max_kilobytes')],
            'quotation' => ['nullable', 'uuid'],
        ]);

        $this->deliverSupplierRequest($request, $graph, null, $data);

        return back()->with('success', 'The request was sent from your Microsoft 365 mailbox.');
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function assertExternalNdaConfirmed(Request $request, ?SupplierQuotation $quotation): void
    {
        $covered = false;

        if ($quotation instanceof SupplierQuotation) {
            $quotation->loadMissing('takeoff');
            $covered = $quotation->takeoff instanceof Takeoff && NdaAccess::covered($quotation->takeoff);
        }

        if (! $covered && $request->filled('takeoff_id')) {
            $takeoff = Takeoff::query()->find($request->integer('takeoff_id'));
            $covered = $takeoff instanceof Takeoff && NdaAccess::covered($takeoff);
        }

        if (! $covered && $request->filled('project_id')) {
            $project = Project::query()->find($request->integer('project_id'));
            $covered = $project instanceof Project && NdaAccess::covered($project);
        }

        if ($covered && ! $request->boolean('nda_confirmed')) {
            throw ValidationException::withMessages([
                'nda_confirmed' => 'Confirm that this NDA material may be sent outside the company.',
            ]);
        }
    }

    private function deliverSupplierRequest(Request $request, MicrosoftGraphMailService $graph, ?SupplierQuotation $quotation = null, ?array $data = null): void
    {
        $sender = $request->user();
        abort_unless($sender instanceof User, 403);
        $this->assertExternalNdaConfirmed($request, $quotation);

        $data ??= $request->validate([
            'email_subject' => ['required', 'string', 'max:255'],
            'email_body' => ['required', 'string', 'max:250000'],
            'email_recipients' => ['required', 'array', 'min:1'],
            'email_recipients.*' => ['required', 'email:filter', 'max:255'],
            'email_files' => ['nullable', 'array'],
            'email_files.*' => ['file', 'max:'.config('takeoffs.max_kilobytes')],
        ]);

        $subject = (string) ($data['subject'] ?? $data['email_subject'] ?? '');
        $body = (string) ($data['body'] ?? $data['email_body'] ?? '');
        $recipientInput = $data['recipients'] ?? $data['email_recipients'] ?? [];

        $recipients = collect(is_array($recipientInput) ? $recipientInput : [])
            ->map(fn (mixed $email): string => strtolower(trim((string) $email)))
            ->filter(fn (string $email): bool => $email !== '')
            ->unique()
            ->values()
            ->all();

        $attachments = [];
        $uploaded = [
            ...$request->file('files', []),
            ...$request->file('email_files', []),
        ];

        foreach ($uploaded as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $bytes = $file->get();
            $attachments[] = [
                'name' => $file->getClientOriginalName() ?: 'attachment',
                'contentType' => $file->getMimeType() ?: 'application/octet-stream',
                'bytes' => is_string($bytes) ? $bytes : '',
            ];
        }

        $quotationId = trim((string) ($data['quotation'] ?? ''));

        if (! $quotation instanceof SupplierQuotation && $quotationId !== '') {
            $quotation = SupplierQuotation::query()->where('uuid', $quotationId)->first();
        }

        if ($quotation instanceof SupplierQuotation) {
            $attachments = [...$this->quotationAttachment($quotation), ...$attachments];
        }

        $total = array_sum(array_map(fn (array $file): int => strlen($file['bytes']), $attachments));

        if ($total > 3_500_000) {
            throw ValidationException::withMessages([
                'files' => 'The attached files are too large to send.',
            ]);
        }

        $html = (bool) preg_match('/<[a-z][\s\S]*>/i', $body);

        if ($html) {
            $body = BidApplicationText::sanitize($body) ?? '';
        }

        if (trim(strip_tags($body)) === '') {
            throw ValidationException::withMessages([
                'body' => 'Write the email before sending it.',
            ]);
        }

        $composed = app(MailboxComposition::class)->apply($sender, $body, $html ? 'HTML' : 'Text', $attachments);

        try {
            $graph->actingAs($sender)->sendComposed(
                '',
                $recipients,
                $subject,
                $composed['content'],
                $composed['type'],
                [],
                [],
                'normal',
                $composed['attachments'],
                $this->mailFromName($sender),
            );
        } catch (MicrosoftGraphException $exception) {
            throw ValidationException::withMessages([
                'body' => $exception->getMessage(),
            ]);
        }

        if ($quotation instanceof SupplierQuotation) {
            $this->rememberSend($quotation, $sender, $recipients, $subject);
        }
    }

    /**
     * @param  list<string>  $recipients
     */
    private function rememberSend(SupplierQuotation $quotation, User $sender, array $recipients, string $subject): void
    {
        $sentAt = now();
        $mailbox = trim((string) $sender->microsoft_mailbox);

        foreach ($recipients as $email) {
            SupplierQuotationSend::query()->create([
                'supplier_quotation_id' => $quotation->id,
                'sent_by_id' => $sender->id,
                'from_mailbox' => $mailbox !== '' ? $mailbox : null,
                'recipient_email' => $email,
                'subject' => mb_substr($subject, 0, 255),
                'sent_at' => $sentAt,
            ]);
        }
    }

    private function withSends(mixed $page): mixed
    {
        $ids = collect($page->items())
            ->flatMap(fn (mixed $group): array => collect(is_array($group) ? ($group['quotes'] ?? []) : [])->pluck('id')->all())
            ->map(fn (mixed $id): int => (int) $id)
            ->filter()
            ->values()
            ->all();

        $sends = $ids === []
            ? collect()
            : SupplierQuotationSend::query()
                ->with('sender:id,name')
                ->whereIn('supplier_quotation_id', $ids)
                ->orderByDesc('sent_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('supplier_quotation_id');

        return $page->setCollection($page->getCollection()->map(function (mixed $group) use ($sends): array {
            $group = is_array($group) ? $group : (array) $group;
            $group['quotes'] = collect($group['quotes'] ?? [])
                ->map(function (mixed $quote) use ($sends): array {
                    $quote = is_array($quote) ? $quote : (array) $quote;
                    $rows = $sends->get((int) ($quote['id'] ?? 0), collect());
                    $quote['sends'] = $rows->map(fn (SupplierQuotationSend $send): array => [
                        'id' => $send->id,
                        'sent_at' => $send->sent_at?->toIso8601String(),
                        'recipient' => $send->recipient_email,
                        'subject' => $send->subject,
                        'sender' => $send->sender?->name,
                        'mailbox' => $send->from_mailbox,
                    ])->values()->all();

                    return $quote;
                })
                ->all();

            return $group;
        }));
    }

    public function destroy(SupplierQuotation $supplierQuotation): RedirectResponse
    {
        $supplierQuotation->delete();

        return back()->with('success', 'Supplier quotation removed.');
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'company_id' => ['nullable', 'integer', Rule::exists(ContactCompany::class, 'id')->whereNull('deleted_at')],
            'manufacturer_id' => ['required', 'integer', 'exists:manufacturers,id'],
            'phone_number' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9()\s\-\.]{5,40}$/'],
            'country' => ['nullable', 'string', 'size:2'],
            'email_address' => ['nullable', 'email:filter', 'max:255'],
            'notes' => ['nullable', 'string'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'service_name' => ['nullable', 'string', 'max:255'],
        ]);

        $contact = ContactDirectoryContact::query()->create([
            'first_name' => trim($data['first_name']),
            'last_name' => $this->blank($data['last_name'] ?? null),
            'job_title' => $this->blank($data['job_title'] ?? null),
            'company_id' => $data['company_id'] ?? null,
            'manufacturer_id' => (int) $data['manufacturer_id'],
            'contact_type' => 'supplier',
            'owner_id' => $request->user()->id,
            'notes' => $this->blank($data['notes'] ?? null),
            'is_active' => true,
        ]);

        if (filled($data['phone_number'] ?? null)) {
            $contact->phoneNumbers()->create([
                'phone_number' => trim($data['phone_number']),
                'country' => $this->blank($data['country'] ?? null) ? strtoupper((string) $data['country']) : null,
                'label' => 'office',
                'is_primary' => true,
            ]);
        }

        if (filled($data['email_address'] ?? null)) {
            $contact->emailAddresses()->create([
                'email_address' => strtolower(trim($data['email_address'])),
                'label' => 'main',
                'is_primary' => true,
            ]);
        }

        $contact->load('company:id,name', 'manufacturer:id,name');
        $payload = ['supplier' => $this->supplierOption($contact)];
        $productName = trim((string) ($data['product_name'] ?? ''));
        $serviceName = trim((string) ($data['service_name'] ?? ''));

        if ($productName !== '') {
            $manufacturer = Manufacturer::query()->findOrFail((int) $data['manufacturer_id']);
            $product = Product::query()
                ->where('manufacturer_id', $manufacturer->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($productName)])
                ->first();

            if (! $product) {
                $product = Product::query()->create([
                    'name' => $productName,
                    'manufacturer_id' => $manufacturer->id,
                    'kind' => preg_match('/\bwindows?\b/i', $productName) === 1 ? Product::KIND_WINDOW : Product::KIND_DOOR,
                ]);
            }

            $product->load(['manufacturer:id,name', 'category:id,name', 'subcategory:id,name']);
            $payload['product'] = $this->productOption($product);
            $payload['manufacturer'] = ['id' => $manufacturer->id, 'name' => $manufacturer->name];
        }

        if ($serviceName !== '') {
            $service = Service::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($serviceName)])
                ->first() ?? Service::query()->create(['name' => $serviceName]);
            $payload['service'] = ['id' => $service->id, 'name' => $service->name];
        }

        return response()->json($payload);
    }

    public function linkManufacturer(Request $request, ContactDirectoryContact $contact): JsonResponse
    {
        abort_unless($contact->contact_type === 'supplier', 422);

        $data = $request->validate([
            'manufacturer_id' => ['required', 'integer', 'exists:manufacturers,id'],
        ]);
        $contact->update(['manufacturer_id' => (int) $data['manufacturer_id']]);
        $contact->load('company:id,name', 'manufacturer:id,name');

        return response()->json(['supplier' => $this->supplierOption($contact)]);
    }

    public function storeManufacturer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
        $name = trim($data['name']);
        $manufacturer = Manufacturer::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if (! $manufacturer) {
            $manufacturer = Manufacturer::query()->create(['name' => $name]);
        }

        return response()->json([
            'manufacturer' => ['id' => $manufacturer->id, 'name' => $manufacturer->name],
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'manufacturer_id' => ['nullable', 'integer', 'exists:manufacturers,id'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'contact_id' => ['nullable', 'integer', Rule::exists(ContactDirectoryContact::class, 'id')->where('contact_type', 'supplier')->whereNull('deleted_at')],
        ]);
        $name = trim($data['name']);
        $supplier = null;
        $manufacturer = null;

        if (filled($data['manufacturer_id'] ?? null)) {
            $manufacturer = Manufacturer::query()->findOrFail((int) $data['manufacturer_id']);
        } elseif (filled($data['contact_id'] ?? null)) {
            $supplier = ContactDirectoryContact::query()->findOrFail((int) $data['contact_id']);
            $manufacturer = $this->manufacturerForSupplier($supplier);
        } elseif (filled($data['supplier_name'] ?? null)) {
            $supplierName = trim((string) $data['supplier_name']);
            $manufacturer = $this->manufacturerNamed($supplierName);
            $supplier = $this->supplierNamed($request, $supplierName, $manufacturer);
        }

        if ($manufacturer === null) {
            throw ValidationException::withMessages([
                'supplier_name' => 'Enter the supplier name and the product name.',
            ]);
        }

        $product = Product::query()
            ->where('manufacturer_id', $manufacturer->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if (! $product) {
            $product = Product::query()->create([
                'name' => $name,
                'manufacturer_id' => $manufacturer->id,
                'kind' => preg_match('/\bwindows?\b/i', $name) === 1 ? Product::KIND_WINDOW : Product::KIND_DOOR,
            ]);
        }

        $product->load(['manufacturer:id,name', 'category:id,name', 'subcategory:id,name']);
        $payload = [
            'product' => $this->productOption($product),
            'manufacturer' => ['id' => $manufacturer->id, 'name' => $manufacturer->name],
        ];

        if ($supplier) {
            $supplier->load('company:id,name', 'manufacturer:id,name');
            $payload['supplier'] = $this->supplierOption($supplier);
        }

        return response()->json($payload);
    }

    private function manufacturerNamed(string $name): Manufacturer
    {
        $manufacturer = Manufacturer::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        return $manufacturer ?? Manufacturer::query()->create(['name' => $name]);
    }

    private function manufacturerForSupplier(ContactDirectoryContact $supplier): Manufacturer
    {
        if ($supplier->manufacturer_id) {
            return Manufacturer::query()->findOrFail((int) $supplier->manufacturer_id);
        }

        $manufacturer = $this->manufacturerNamed($supplier->supplierLabel());
        $supplier->update(['manufacturer_id' => $manufacturer->id]);

        return $manufacturer;
    }

    private function supplierNamed(Request $request, string $name, Manufacturer $manufacturer): ContactDirectoryContact
    {
        $needle = mb_strtolower($name);
        $supplier = ContactDirectoryContact::query()
            ->with('company:id,name')
            ->where('contact_type', 'supplier')
            ->get()
            ->first(function (ContactDirectoryContact $contact) use ($needle): bool {
                return mb_strtolower($contact->supplierLabel()) === $needle
                    || mb_strtolower($contact->fullName()) === $needle;
            });

        if ($supplier) {
            if (! $supplier->manufacturer_id) {
                $supplier->update(['manufacturer_id' => $manufacturer->id]);
            }

            return $supplier;
        }

        return ContactDirectoryContact::query()->create([
            'first_name' => $name,
            'supplier_name' => $name,
            'manufacturer_id' => $manufacturer->id,
            'contact_type' => 'supplier',
            'owner_id' => $request->user()->id,
            'is_active' => true,
        ]);
    }

    public function readPdf(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('takeoffs.max_kilobytes')],
        ]);
        TakeoffPdfScope::assertPdf($request->file('file'));

        return response()->json(SupplierQuotationPdfReader::read(
            $request->file('file'),
            Product::query()->orderBy('name')->get(['id', 'name'])->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
            ])->all(),
            $this->suppliers(),
        ));
    }

    /**
     * @param  list<mixed>  $quotes
     * @return list<array<string, mixed>>
     */
    private function prepareQuotes(array $quotes, int $takeoffId, ?SupplierQuotation $existing = null): array
    {
        $quotes = array_values(array_filter($quotes, 'is_array'));

        if ($quotes === []) {
            throw ValidationException::withMessages(['quotes' => 'Add a quotation.']);
        }

        $claimed = [];
        $suppliers = [];
        $prepared = [];

        foreach ($quotes as $index => $quote) {
            $contactId = (int) ($quote['contact_id'] ?? 0);

            if ($contactId > 0 && isset($suppliers[$contactId])) {
                throw ValidationException::withMessages([
                    'quotes.'.$index.'.contact_id' => 'This supplier already has a quote on this takeoff.',
                ]);
            }

            if ($contactId > 0) {
                $suppliers[$contactId] = true;
            }

            $kept = $existing && $index === 0 ? $existing : null;
            $requested = $this->blank($quote['quote_number'] ?? null);

            if ($kept && $requested === null) {
                $requested = $kept->quote_number;
            }

            $quote['quote_number'] = $this->resolveQuoteNumber($requested, $claimed, $kept);
            $claimed[] = $quote['quote_number'];
            $prepared[] = $quote;
        }

        return $prepared;
    }

    /**
     * @param  list<string>  $claimed
     */
    private function resolveQuoteNumber(?string $requested, array $claimed, ?SupplierQuotation $existing): string
    {
        if ($requested !== null && $this->numberIsFree($requested, $claimed, $existing?->id)) {
            return $requested;
        }

        return $this->nextFreeNumber($claimed);
    }

    /**
     * @param  list<string>  $claimed
     */
    private function numberIsFree(string $number, array $claimed, ?int $ignoreId = null): bool
    {
        if (in_array($number, $claimed, true)) {
            return false;
        }

        return ! SupplierQuotation::query()
            ->where('quote_number', $number)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * @param  list<string>  $claimed
     */
    private function nextFreeNumber(array $claimed): string
    {
        $candidate = SupplierQuotation::nextNumber();

        foreach ($claimed as $number) {
            if (SupplierQuotation::isSeriesNumber($number) && strcmp($number, $candidate) >= 0) {
                $candidate = SupplierQuotation::incrementNumber($number);
            }
        }

        while (! $this->numberIsFree($candidate, $claimed)) {
            $candidate = SupplierQuotation::incrementNumber($candidate);
        }

        return $candidate;
    }

    private function supplierAlreadyQuoted(int $takeoffId, int $contactId, ?int $ignoreId = null): bool
    {
        if ($contactId === 0) {
            return false;
        }

        return SupplierQuotation::query()
            ->where('takeoff_id', $takeoffId)
            ->where('contact_id', $contactId)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    private function storeQuotes(Request $request): ?SupplierQuotation
    {
        $takeoffId = (int) $request->validate([
            'takeoff_id' => ['required', 'integer', 'exists:takeoffs,id'],
        ])['takeoff_id'];
        $quotes = $this->prepareQuotes(is_array($request->input('quotes')) ? $request->input('quotes') : [], $takeoffId);
        $saved = null;

        foreach ($quotes as $index => $quote) {
            $current = $this->persistQuote($takeoffId, $quote, 'quotes.'.$index.'.', null, $request->user()->id, $request->file('quotes.'.$index.'.file'));
            $saved ??= $current;
        }

        return $saved;
    }

    private function updateQuotes(Request $request, SupplierQuotation $quotation): ?SupplierQuotation
    {
        $takeoffId = (int) $request->validate([
            'takeoff_id' => ['required', 'integer', 'exists:takeoffs,id'],
        ])['takeoff_id'];
        $quotes = $this->prepareQuotes(is_array($request->input('quotes')) ? $request->input('quotes') : [], $takeoffId, $quotation);

        $saved = $this->persistQuote($takeoffId, $quotes[0], 'quotes.0.', $quotation, $request->user()->id, $request->file('quotes.0.file'));

        foreach (array_slice($quotes, 1) as $offset => $quote) {
            if (! is_array($quote)) {
                continue;
            }

            $index = $offset + 1;
            $this->persistQuote($takeoffId, $quote, 'quotes.'.$index.'.', null, $request->user()->id, $request->file('quotes.'.$index.'.file'));
        }

        return $saved;
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function persistQuote(int $takeoffId, array $quote, string $prefix, ?SupplierQuotation $existing, int $userId, mixed $file): SupplierQuotation
    {
        foreach (['products', 'opening_lines'] as $key) {
            if (! isset($quote[$key]) || ! is_array($quote[$key])) {
                continue;
            }

            foreach ($quote[$key] as &$row) {
                if (is_array($row) && isset($row['unit_price']) && is_string($row['unit_price'])) {
                    $row['unit_price'] = str_replace([',', '$', ' '], '', $row['unit_price']);
                }
            }
            unset($row);
        }

        $validator = validator($quote, [
            'contact_id' => ['required', 'integer', Rule::exists(ContactDirectoryContact::class, 'id')->where('contact_type', 'supplier')->whereNull('deleted_at'), function (string $attribute, mixed $value, \Closure $fail) use ($takeoffId, $existing): void {
                if ($this->supplierAlreadyQuoted($takeoffId, (int) $value, $existing?->id)) {
                    $fail('This supplier already has a quote on this takeoff.');
                }
            }],
            'quote_number' => ['nullable', 'string', 'max:100'],
            'quote_date' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'included_scope' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
            'pricing_notes' => ['nullable', 'string', 'max:20000'],
            'products' => ['nullable', 'array'],
            'products.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'products.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'products.*.notes' => ['nullable', 'string', 'max:2000'],
            'revisions' => ['nullable', 'array'],
            'revisions.*.label' => ['nullable', 'string', 'max:100'],
            'revisions.*.notes' => ['nullable', 'string', 'max:5000'],
            'revisions.*.revised_by' => ['nullable', 'string', 'max:255'],
            'revisions.*.revised_on' => ['nullable', 'date'],
            'opening_ids' => ['nullable', 'array'],
            'opening_ids.*' => ['integer', Rule::exists(TakeoffOpening::class, 'id')->where('takeoff_id', $takeoffId)],
            'opening_lines' => ['nullable', 'array'],
            'opening_lines.*.opening_id' => ['required', 'integer', Rule::exists(TakeoffOpening::class, 'id')->where('takeoff_id', $takeoffId)],
            'opening_lines.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'opening_lines.*.service_id' => ['nullable', 'integer', 'exists:services,id'],
            'opening_lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'opening_lines.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            $messages = [];

            foreach ($validator->errors()->messages() as $field => $errors) {
                $messages[$prefix.$field] = $errors[0] ?? 'Check this field.';
            }

            throw ValidationException::withMessages($messages);
        }

        $seenProducts = [];
        $seenServices = [];

        foreach ($quote['opening_lines'] ?? [] as $index => $line) {
            if (! is_array($line)) {
                continue;
            }

            $productId = (int) ($line['product_id'] ?? 0);
            $serviceId = (int) ($line['service_id'] ?? 0);

            if ($productId > 0 && isset($seenProducts[$productId])) {
                throw ValidationException::withMessages([
                    $prefix.'opening_lines.'.$index.'.product_id' => 'That product is already on another opening.',
                ]);
            }

            if ($serviceId > 0 && isset($seenServices[$serviceId])) {
                throw ValidationException::withMessages([
                    $prefix.'opening_lines.'.$index.'.service_id' => 'That service is already on another opening.',
                ]);
            }

            if ($productId > 0) {
                $seenProducts[$productId] = true;
            }

            if ($serviceId > 0) {
                $seenServices[$serviceId] = true;
            }
        }

        if ($file instanceof UploadedFile) {
            TakeoffPdfScope::assertPdf($file);
            $path = $file->store('supplier-quotations', config('takeoffs.disk'));

            if (! is_string($path)) {
                throw ValidationException::withMessages([$prefix.'file' => 'The file could not be stored.']);
            }
        }

        $data = $validator->validated();
        $contact = ContactDirectoryContact::query()->with('company:id,name')->findOrFail($data['contact_id']);
        $attributes = [
            'takeoff_id' => $takeoffId,
            'contact_id' => $contact->id,
            'supplier_name' => $contact->supplierLabel(),
            'quote_number' => $this->blank($data['quote_number'] ?? null),
            'quote_date' => $data['quote_date'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'included_scope' => $this->blank($data['included_scope'] ?? null),
            'exclusions' => $this->blank($data['exclusions'] ?? null),
            'pricing_notes' => $this->blank($data['pricing_notes'] ?? null),
            'created_by' => $userId,
        ];

        if ($file instanceof UploadedFile && isset($path)) {
            if ($existing?->storage_path) {
                Storage::disk(config('takeoffs.disk'))->delete($existing->storage_path);
            }

            $attributes['storage_path'] = $path;
            $attributes['original_filename'] = $file->getClientOriginalName();
        }

        if ($existing) {
            unset($attributes['created_by']);
            $existing->update($attributes);
            $saved = $existing;
        } else {
            $saved = SupplierQuotation::query()->create($attributes);
        }

        $items = [];

        foreach ($data['products'] ?? [] as $product) {
            $items[(int) $product['product_id']] = [
                'product_id' => (int) $product['product_id'],
                'unit_price' => ($product['unit_price'] ?? null) === null || $product['unit_price'] === '' ? null : $product['unit_price'],
                'notes' => filled($product['notes'] ?? null) ? trim((string) $product['notes']) : null,
            ];
        }

        $revisions = [];
        $revisedBy = (string) (User::query()->whereKey($userId)->value('name') ?? '');

        foreach ($data['revisions'] ?? [] as $revision) {
            $payload = $this->revisionPayload($revision, $revisedBy);

            if ($payload !== null) {
                $revisions[$payload['label']] = $payload;
            }
        }

        $this->syncItems($saved, array_values($items));
        $this->syncRevisions($saved, array_values($revisions));

        $openingIds = array_key_exists('opening_ids', $quote)
            ? array_map('intval', $data['opening_ids'] ?? [])
            : $saved->openings()->pluck('takeoff_openings.id')->map(fn ($id): int => (int) $id)->all();

        if (array_key_exists('opening_ids', $quote)) {
            $this->syncOpenings($saved, $openingIds);
        }

        if (array_key_exists('opening_lines', $quote)) {
            $this->syncOpeningLines($saved, $data['opening_lines'] ?? [], $openingIds);
        }

        return $saved;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $openingIds
     */
    private function syncOpeningLines(SupplierQuotation $quotation, array $lines, array $openingIds): void
    {
        $allowed = array_flip($openingIds);
        $quotation->openingLines()->delete();
        $seen = [];
        $order = 0;

        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $openingId = (int) ($line['opening_id'] ?? 0);

            if (! isset($allowed[$openingId])) {
                continue;
            }

            $productId = filled($line['product_id'] ?? null) ? (int) $line['product_id'] : null;
            $serviceId = filled($line['service_id'] ?? null) ? (int) $line['service_id'] : null;

            if ($productId && $serviceId) {
                $serviceId = null;
            }

            if (! $productId && ! $serviceId) {
                continue;
            }

            $key = $openingId.'-'.($productId ? 'p'.$productId : 's'.$serviceId);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $order++;
            $quotation->openingLines()->create([
                'takeoff_opening_id' => $openingId,
                'product_id' => $productId,
                'service_id' => $serviceId,
                'unit_price' => ($line['unit_price'] ?? null) === null || $line['unit_price'] === '' ? null : $line['unit_price'],
                'notes' => filled($line['notes'] ?? null) ? trim((string) $line['notes']) : null,
                'sort_order' => $order,
            ]);
        }
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function services(): array
    {
        return Service::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
            ])
            ->all();
    }

    public function file(SupplierQuotation $supplierQuotation): BinaryFileResponse
    {
        $this->authorize('view', $supplierQuotation);
        abort_unless($supplierQuotation->storage_path, 404);
        app(UserActivityLogger::class)->logFileAccess(request()->user(), request(), 'preview', $supplierQuotation, NdaAccess::fileMetadata($supplierQuotation));
        $filename = str_replace(['"', '\\', "\r", "\n"], '', (string) $supplierQuotation->original_filename);

        return response()->file(Storage::disk(config('takeoffs.disk'))->path($supplierQuotation->storage_path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * @return list<array{id: int, name: string, supplier_name: ?string, kind: ?string}>
     */
    private function products(): array
    {
        return Product::query()
            ->with([
                'manufacturer:id,name',
                'category:id,name',
                'subcategory:id,name',
                'productKind:id,name',
                'productFireLabel:id,name',
                'productThickness:id,name',
                'statePrices:id,product_id,price',
            ])
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'kind_id',
                'manufacturer_id',
                'product_category_id',
                'product_subcategory_id',
                'ada',
                'fire_label_id',
                'thickness_id',
            ])
            ->map(fn (Product $product): array => $this->productOption($product))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Request $request, ?int $userId, ?SupplierQuotation $existing = null): array
    {
        $data = $request->validate([
            'takeoff_id' => ['required', 'integer', 'exists:takeoffs,id'],
            'contact_id' => ['required', 'integer', Rule::exists(ContactDirectoryContact::class, 'id')->where('contact_type', 'supplier')->whereNull('deleted_at'), function (string $attribute, mixed $value, \Closure $fail) use ($request, $existing): void {
                if ($this->supplierAlreadyQuoted((int) $request->input('takeoff_id'), (int) $value, $existing?->id)) {
                    $fail('This supplier already has a quote on this takeoff.');
                }
            }],
            'quote_number' => ['nullable', 'string', 'max:100'],
            'quote_date' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'included_scope' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
            'pricing_notes' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('takeoffs.max_kilobytes')],
        ]);

        $contact = ContactDirectoryContact::query()->with('company:id,name')->findOrFail($data['contact_id']);
        $requestedNumber = $this->blank($data['quote_number'] ?? null);

        if ($existing && $requestedNumber === null) {
            $requestedNumber = $existing->quote_number;
        }

        $attributes = [
            'takeoff_id' => (int) $data['takeoff_id'],
            'contact_id' => $contact->id,
            'supplier_name' => $contact->supplierLabel(),
            'quote_number' => $this->resolveQuoteNumber($requestedNumber, [], $existing),
            'quote_date' => $data['quote_date'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'included_scope' => $this->blank($data['included_scope'] ?? null),
            'exclusions' => $this->blank($data['exclusions'] ?? null),
            'pricing_notes' => $this->blank($data['pricing_notes'] ?? null),
            'created_by' => $userId,
        ];

        if ($request->file('file') instanceof UploadedFile) {
            TakeoffPdfScope::assertPdf($request->file('file'));
            $path = $request->file('file')->store('supplier-quotations', config('takeoffs.disk'));

            if (! is_string($path)) {
                throw ValidationException::withMessages(['file' => 'The file could not be stored.']);
            }

            if ($existing?->storage_path) {
                Storage::disk(config('takeoffs.disk'))->delete($existing->storage_path);
            }

            $attributes['storage_path'] = $path;
            $attributes['original_filename'] = $request->file('file')->getClientOriginalName();
        }

        return $attributes;
    }

    /**
     * @return list<array{product_id: int, unit_price: mixed, notes: ?string}>|null
     */
    private function items(Request $request): ?array
    {
        if (! $request->exists('products')) {
            return null;
        }

        $rows = $request->input('products');

        if (! is_array($rows)) {
            return [];
        }

        $parsed = [];

        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            if (isset($row['unit_price']) && is_string($row['unit_price'])) {
                $row['unit_price'] = str_replace([',', '$', ' '], '', $row['unit_price']);
            }

            $validator = validator($row, [
                'product_id' => ['required', 'integer', 'exists:products,id'],
                'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ]);

            if ($validator->fails()) {
                $messages = [];

                foreach ($validator->errors()->messages() as $field => $errors) {
                    $messages['products.'.$index.'.'.$field] = $errors[0] ?? 'Check this field.';
                }

                throw ValidationException::withMessages($messages);
            }

            $data = $validator->validated();
            $parsed[(int) $data['product_id']] = [
                'product_id' => (int) $data['product_id'],
                'unit_price' => ($data['unit_price'] ?? null) === null || $data['unit_price'] === '' ? null : $data['unit_price'],
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ];
        }

        return array_values($parsed);
    }

    /**
     * @param  list<array{product_id: int, unit_price: mixed, notes: ?string}>  $items
     */
    private function syncItems(SupplierQuotation $quotation, array $items): void
    {
        $quotation->items()->delete();

        foreach ($items as $index => $item) {
            $quotation->items()->create($item + ['sort_order' => $index + 1]);
        }
    }

    /**
     * @return list<array{label: string}>|null
     */
    private function revisions(Request $request): ?array
    {
        if (! $request->exists('revisions')) {
            return null;
        }

        $rows = $request->input('revisions');

        if (! is_array($rows)) {
            return [];
        }

        $parsed = [];
        $revisedBy = (string) ($request->user()?->name ?? '');

        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $payload = $this->revisionPayload($row, $revisedBy);

            if ($payload === null) {
                continue;
            }

            if (strlen($payload['label']) > 100) {
                throw ValidationException::withMessages([
                    'revisions.'.$index.'.label' => 'A revision must be 100 characters or less.',
                ]);
            }

            if ($payload['notes'] !== null && strlen($payload['notes']) > 5000) {
                throw ValidationException::withMessages([
                    'revisions.'.$index.'.notes' => 'Revision notes must be 5000 characters or less.',
                ]);
            }

            if (strlen($payload['revised_by']) > 255) {
                throw ValidationException::withMessages([
                    'revisions.'.$index.'.revised_by' => 'Revised by must be 255 characters or less.',
                ]);
            }

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $payload['revised_on']) || strtotime($payload['revised_on']) === false) {
                throw ValidationException::withMessages([
                    'revisions.'.$index.'.revised_on' => 'Enter a valid revision date.',
                ]);
            }

            $parsed[$payload['label']] = $payload;
        }

        return array_values($parsed);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{label: string, notes: ?string, revised_by: string, revised_on: string}|null
     */
    private function revisionPayload(array $row, string $revisedBy): ?array
    {
        $label = trim((string) ($row['label'] ?? ''));

        if ($label === '') {
            return null;
        }

        $notes = trim((string) ($row['notes'] ?? ''));
        $name = trim((string) ($row['revised_by'] ?? ''));
        $revisedOn = trim((string) ($row['revised_on'] ?? ''));

        return [
            'label' => $label,
            'notes' => $notes === '' ? null : $notes,
            'revised_by' => $name !== '' ? $name : $revisedBy,
            'revised_on' => $revisedOn !== '' ? $revisedOn : now()->toDateString(),
        ];
    }

    /**
     * @param  list<array{label: string}>  $revisions
     */
    private function syncRevisions(SupplierQuotation $quotation, array $revisions): void
    {
        $quotation->revisions()->delete();

        foreach ($revisions as $index => $revision) {
            $quotation->revisions()->create($revision + ['sort_order' => $index + 1]);
        }

        $quotation->update([
            'revision_label' => $revisions === [] ? null : $revisions[array_key_last($revisions)]['label'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(SupplierQuotation $quotation): array
    {
        $project = $quotation->takeoff?->project;
        $projectLabel = trim(($project?->project_number ? $project->project_number.' — ' : '').($project?->name ?? ''));
        $lines = $quotation->relationLoaded('openingLines') ? $quotation->openingLines : collect();
        $productsByOpening = [];
        $lineNames = [];

        foreach ($lines as $line) {
            $name = trim((string) ($line->product?->name ?: $line->service?->name));

            if ($name === '') {
                continue;
            }

            $productsByOpening[(int) $line->takeoff_opening_id][] = $name;
            $lineNames[] = $name;
        }

        return [
            'id' => $quotation->id,
            'uuid' => $quotation->uuid,
            'takeoff_id' => $quotation->takeoff_id,
            'takeoff_uuid' => $quotation->takeoff?->uuid,
            'takeoff_title' => $quotation->takeoff?->title,
            'project_label' => $projectLabel !== '' ? $projectLabel : null,
            'contact_id' => $quotation->contact_id,
            'supplier_name' => $quotation->supplier?->supplierLabel() ?: $quotation->supplier_name,
            'quote_number' => $quotation->quote_number,
            'revision_label' => $quotation->revisions->pluck('label')->filter()->implode(', ') ?: $quotation->revision_label,
            'quote_date' => $quotation->quote_date?->toDateString(),
            'expires_at' => $quotation->expires_at?->toDateString(),
            'expired' => $quotation->expired(),
            'openings' => $quotation->openings
                ->sortBy(fn (TakeoffOpening $opening): int => (int) $opening->id)
                ->map(fn (TakeoffOpening $opening): array => [
                    'id' => $opening->id,
                    'label' => trim($opening->label().' · '.ucfirst((string) $opening->opening_type)),
                    'decision' => $opening->pivot->decision ?? 'pending',
                    'products' => array_values(array_unique($productsByOpening[(int) $opening->id] ?? [])),
                ])
                ->filter(fn (array $opening): bool => $opening['label'] !== '')
                ->values()
                ->all(),
            'item_count' => $quotation->items->count(),
            'total' => $quotation->items->isEmpty()
                ? null
                : number_format((float) $quotation->items->sum(fn (SupplierQuotationItem $item): float => (float) ($item->unit_price ?? 0)), 2, '.', ''),
            'product_names' => $quotation->items
                ->map(fn (SupplierQuotationItem $item): ?string => $item->product?->name)
                ->merge($lineNames)
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'updated_at' => $quotation->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(SupplierQuotation $quotation): array
    {
        return [
            ...$this->summary($quotation),
            'included_scope' => $quotation->included_scope,
            'exclusions' => $quotation->exclusions,
            'pricing_notes' => $quotation->pricing_notes,
            'revisions' => $quotation->revisions->map(fn (SupplierQuotationRevision $revision): array => [
                'label' => $revision->label,
                'notes' => $revision->notes,
                'revised_by' => $revision->revised_by,
                'revised_on' => $revision->revised_on?->toDateString(),
            ])->values()->all(),
            'original_filename' => $quotation->original_filename,
            'file_url' => $quotation->storage_path ? route('admin.supplier-quotations.file', $quotation) : null,
            'opening_ids' => $quotation->openings->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
            'products' => $quotation->items->map(fn (SupplierQuotationItem $item): array => [
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'unit_price' => $item->unit_price !== null ? (string) $item->unit_price : '',
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function suppliers(?int $includeId = null): array
    {
        return ContactDirectoryContact::query()
            ->with([
                'company:id,name',
                'manufacturer:id,name',
                'emailAddresses:id,contact_id,email_address,label,is_primary',
            ])
            ->where('contact_type', 'supplier')
            ->where(function ($query) use ($includeId): void {
                $query->where('is_active', true);

                if ($includeId) {
                    $query->orWhere('id', $includeId);
                }
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (ContactDirectoryContact $contact): array => $this->supplierOption($contact))
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function companies(): array
    {
        return ContactCompany::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ContactCompany $company): array => [
                'id' => $company->id,
                'name' => $company->name,
            ])
            ->all();
    }

    /**
     * @return array{id: int, label: string}
     */
    private function supplierOption(ContactDirectoryContact $contact): array
    {
        $company = trim((string) $contact->supplier_name) ?: trim((string) $contact->company?->name);
        $emails = $contact->emailAddresses
            ->sortBy(fn ($email): string => sprintf('%d-%08d', $email->is_primary ? 0 : 1, $email->id))
            ->map(fn ($email): array => [
                'id' => $email->id,
                'email' => (string) $email->email_address,
                'label' => (string) ($email->label ?? ''),
                'is_primary' => (bool) $email->is_primary,
            ])
            ->values()
            ->all();

        return [
            'id' => $contact->id,
            'label' => $contact->supplierLabel(),
            'manufacturer_id' => $contact->manufacturer_id,
            'company' => $company,
            'contact' => $contact->fullName(),
            'email' => (string) ($emails[0]['email'] ?? ''),
            'emails' => $emails,
        ];
    }

    /**
     * @return array{id: int, name: string, kind: ?string, manufacturer_id: ?int, supplier_name: ?string, category_name: ?string, subcategory_name: ?string, ada: ?bool, fire_label: ?string, thickness: ?string}
     */
    private function productOption(Product $product): array
    {
        $statePrice = $product->statePrices->first(
            fn ($row): bool => $row->price !== null && $row->price !== '',
        );

        return [
            'id' => $product->id,
            'name' => $product->name,
            'kind' => $product->kind,
            'manufacturer_id' => $product->manufacturer_id,
            'supplier_name' => $product->manufacturer?->name,
            'category_name' => $product->category?->name,
            'subcategory_name' => $product->subcategory?->name,
            'ada' => $product->ada === null ? null : (bool) $product->ada,
            'fire_label' => $product->fire_label,
            'thickness' => $product->thickness,
            'price' => $statePrice ? (string) $statePrice->price : '',
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function manufacturers(): array
    {
        return Manufacturer::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Manufacturer $manufacturer): array => [
                'id' => $manufacturer->id,
                'name' => $manufacturer->name,
            ])
            ->all();
    }

    /**
     * @return array{emailTemplates: list<array{id: int, uuid: string, name: string, body: string}>, salesTeam: list<array{name: string, email: string}>, sender: array{name: string, title: string, phone: string, email: string}}
     */
    private function emailProps(?User $sender): array
    {
        return [
            'sender' => [
                'name' => (string) ($sender?->name ?? ''),
                'title' => (string) ($sender?->job_title ?? ''),
                'phone' => (string) ($sender?->phones()->value('phone') ?: $sender?->employee?->phone_number ?: ''),
                'email' => (string) ($sender?->email ?? ''),
                'mailbox' => (string) ($sender?->microsoft_mailbox ?? ''),
                'role' => trim((string) ($sender?->profile_title ?? '')),
            ],
            'companyName' => $this->companyDisplayName(),
            'companyWebsite' => $this->companyWebsite(),
            'companyAddress' => $this->companyAddress(),
            'emailTemplates' => $sender instanceof User
                ? EmailTemplate::query()
                    ->forSupplierQuotations($sender)
                    ->orderBy('category')
                    ->orderBy('name')
                    ->get(['id', 'uuid', 'name', 'subject', 'category', 'body'])
                    ->map(function (EmailTemplate $template): array {
                        $renderer = app(EmailTemplateRenderer::class);

                        return [
                            'id' => $template->id,
                            'uuid' => $template->uuid,
                            'name' => $template->name,
                            'subject' => (string) $template->subject,
                            'category' => (string) $template->category,
                            'body' => $renderer->toHtml((string) $template->body),
                        ];
                    })
                    ->values()
                    ->all()
                : [],
            'emailCategories' => EmailTemplate::categoryOptionList(),
            'salesTeam' => $this->salesRecipients($sender instanceof User ? $sender : null, withNames: true),
        ];
    }

    private function mailFromName(User $sender): string
    {
        return collect([$this->companyDisplayName(), trim((string) $sender->name)])
            ->filter(fn (string $part): bool => $part !== '')
            ->implode(' - ');
    }

    private function companyDisplayName(): string
    {
        $company = $this->activeCompany();
        $legal = trim((string) ($company?->legal_name ?? ''));
        $name = trim((string) ($company?->name ?? ''));

        return $legal !== '' ? $legal : ($name !== '' ? $name : 'Gateway Door Systems LLC');
    }

    private function companyWebsite(): string
    {
        return trim((string) ($this->activeCompany()?->website_url ?? ''));
    }

    private function companyAddress(): string
    {
        $company = $this->activeCompany();
        $cityLine = collect([$company?->city, $company?->state])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
        $postal = trim((string) ($company?->postal_code ?? ''));

        return collect([
            $company?->address_line_1,
            $company?->address_line_2,
            trim($cityLine.($postal !== '' ? ' '.$postal : '')),
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
    }

    private function activeCompany(): ?Company
    {
        return Company::query()->where('is_active', true)->latest('id')->first([
            'name', 'legal_name', 'website_url', 'contact_url', 'address_line_1', 'address_line_2', 'city', 'state', 'postal_code',
        ]);
    }

    /**
     * @return list<string>|list<array{name: string, email: string}>
     */
    private function salesRecipients(?User $sender, bool $withNames = false): array
    {
        $mailbox = strtolower(trim((string) ($sender?->microsoft_mailbox ?? '')));

        return User::query()
            ->with('emails:id,user_id,email,is_primary')
            ->whereHas('level', fn ($query) => $query->where('name', UserLevel::SUPER_SALES_MANAGER))
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($mailbox, $withNames): array|string|null {
                $email = strtolower(trim((string) (
                    $user->emails->firstWhere('is_primary', true)?->email
                    ?: $user->emails->first()?->email
                    ?: $user->email
                )));

                if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || $email === $mailbox) {
                    return null;
                }

                return $withNames ? ['name' => $user->name, 'email' => $email] : $email;
            })
            ->filter()
            ->unique(fn (array|string $recipient): string => is_array($recipient) ? $recipient['email'] : $recipient)
            ->values()
            ->all();
    }

    /**
     * @param  list<array{name: string, contentType: string, bytes: string}>  $attachments
     */
    private function deliverSalesMail(
        User $sender,
        MicrosoftGraphMailService $graph,
        ?Project $project,
        ?SupplierQuotation $quotation,
        string $subject,
        string $body,
        array $attachments,
    ): void {
        $subject = $this->fillSalesMail($subject, $project, $quotation);
        $body = BidApplicationText::sanitize($this->fillSalesMail($body, $project, $quotation));

        if ($subject === '' || $body === null) {
            throw ValidationException::withMessages([
                'body' => 'Write the email before sending it.',
            ]);
        }

        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $subject.' '.$body, $leftover);
        $tokens = array_values(array_unique($leftover[1] ?? []));

        if ($tokens !== []) {
            throw ValidationException::withMessages([
                'body' => 'Fill in or remove these placeholders before sending: {{'.implode('}}, {{', $tokens).'}}',
            ]);
        }

        $recipients = $this->salesRecipients($sender);

        if ($recipients === []) {
            throw ValidationException::withMessages([
                'body' => 'The sales team has no email address to receive this quotation.',
            ]);
        }

        $composed = app(MailboxComposition::class)->apply($sender, $body, 'HTML', $attachments);

        try {
            $graph->actingAs($sender)->sendComposed(
                '',
                $recipients,
                $subject,
                $composed['content'],
                $composed['type'],
                [],
                [],
                'normal',
                $composed['attachments'],
                $this->mailFromName($sender),
            );
        } catch (MicrosoftGraphException $exception) {
            throw ValidationException::withMessages([
                'body' => $exception->getMessage(),
            ]);
        }
    }

    private function fillSalesMail(string $text, ?Project $project, ?SupplierQuotation $quotation = null): string
    {
        return trim(strtr($text, [
            '{{project_name}}' => (string) ($project?->name ?? ''),
            '{{project_number}}' => (string) ($project?->project_number ?? ''),
            '{{takeoff}}' => (string) ($quotation?->takeoff?->title ?? ''),
            '{{supplier}}' => (string) ($quotation ? ($quotation->supplier?->supplierLabel() ?: $quotation->supplier_name) : ''),
            '{{quote_number}}' => (string) ($quotation?->quote_number ?? ''),
            '{{quote_date}}' => $quotation?->quote_date?->format('m/d/Y') ?? '',
            '{{expires_at}}' => $quotation?->expires_at?->format('m/d/Y') ?? '',
        ]));
    }

    /**
     * @return list<array{id: int, name: string, project_number: string|null, label: string}>
     */
    private function projectChoices(mixed $user): array
    {
        $query = Project::query()->orderBy('name');

        if ($user instanceof User) {
            ProjectAccess::limitToAccessible($query, $user);
        }

        return NdaAccess::markRows($query
            ->get(['id', 'name', 'project_number', 'site_address_line_1', 'site_address_line_2', 'site_city', 'site_state', 'site_postal_code'])
            ->map(function (Project $project): array {
                $label = trim(($project->project_number ? $project->project_number.' — ' : '').$project->name);
                $cityLine = collect([$project->site_city, $project->site_state])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
                $postal = trim((string) $project->site_postal_code);

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'project_number' => $project->project_number,
                    'address' => collect([
                        $project->site_address_line_1,
                        $project->site_address_line_2,
                        trim($cityLine.($postal !== '' ? ' '.$postal : '')),
                    ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', '),
                    'label' => $label !== '' ? $label : 'Project',
                ];
            })
            ->values()
            ->all(), 'project');
    }

    /**
     * @return list<array{name: string, contentType: string, bytes: string}>
     */
    private function quotationAttachment(SupplierQuotation $quotation): array
    {
        if (! is_string($quotation->storage_path) || $quotation->storage_path === '') {
            return [];
        }

        $disk = Storage::disk(config('takeoffs.disk'));

        if (! $disk->exists($quotation->storage_path)) {
            throw ValidationException::withMessages([
                'body' => 'The quotation file is no longer on file.',
            ]);
        }

        $bytes = $disk->get($quotation->storage_path);

        if (! is_string($bytes) || strlen($bytes) > 3_500_000) {
            throw ValidationException::withMessages([
                'body' => 'The quotation file is too large to attach. Uncheck the file and send the message.',
            ]);
        }

        return [[
            'name' => $quotation->original_filename ?: 'supplier-quotation.pdf',
            'contentType' => 'application/pdf',
            'bytes' => $bytes,
        ]];
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function takeoffs(): array
    {
        if (SupplierQuotationOverview::available()) {
            return NdaAccess::markRows(SupplierQuotationOverview::takeoffOptions(), 'takeoff');
        }

        return NdaAccess::markRows(Takeoff::query()
            ->with([
                'project:id,name,project_number',
                'openings:id,takeoff_id,tag,opening_type,quantity,fire_requirement,ballistic_requirement,scheduled_thickness',
                'supplierQuotations' => fn ($query) => $query->reorder()->select('id', 'takeoff_id', 'contact_id'),
            ])
            ->orderByDesc('updated_at')
            ->get(['id', 'uuid', 'project_id', 'title', 'revision_number'])
            ->map(function (Takeoff $takeoff): array {
                $project = $takeoff->project;
                $projectLabel = trim(($project?->project_number ? $project->project_number.' — ' : '').($project?->name ?? ''));
                $revision = $takeoff->revision_number ? ' · Rev '.$takeoff->revision_number : '';
                $title = trim((string) $takeoff->title.$revision) ?: 'Takeoff';

                return [
                    'id' => $takeoff->id,
                    'label' => trim(($projectLabel !== '' ? $projectLabel.' · ' : '').$title),
                    'title' => $title,
                    'project_id' => $project?->id ? (int) $project->id : null,
                    'project_label' => $projectLabel !== '' ? $projectLabel : null,
                    'project_name' => filled($project?->name) ? (string) $project->name : null,
                    'project_number' => filled($project?->project_number) ? (string) $project->project_number : null,
                    'openings' => $takeoff->openings
                        ->sortBy(fn (TakeoffOpening $opening): int => (int) $opening->id)
                        ->map(fn (TakeoffOpening $opening): array => [
                            'id' => $opening->id,
                            'label' => $opening->label().' · '.ucfirst((string) $opening->opening_type),
                            'opening_type' => (string) $opening->opening_type,
                            'quantity' => $opening->quantity !== null ? (string) $opening->quantity : null,
                            'fire_requirement' => filled($opening->fire_requirement) ? (string) $opening->fire_requirement : null,
                            'ballistic_requirement' => filled($opening->ballistic_requirement) ? (string) $opening->ballistic_requirement : null,
                            'scheduled_thickness' => filled($opening->scheduled_thickness) ? (string) $opening->scheduled_thickness : null,
                        ])
                        ->values()
                        ->all(),
                    'used_supplier_ids' => $takeoff->supplierQuotations
                        ->pluck('contact_id')
                        ->filter()
                        ->map(fn (mixed $id): int => (int) $id)
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->all(), 'takeoff');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function openingLineRows(Request $request): array
    {
        $rows = $request->input('opening_lines');

        if (! is_array($rows)) {
            return [];
        }

        $seenProducts = [];
        $seenServices = [];
        $lines = [];

        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            if (isset($row['unit_price']) && is_string($row['unit_price'])) {
                $row['unit_price'] = str_replace([',', '$', ' '], '', $row['unit_price']);
            }

            $productId = (int) ($row['product_id'] ?? 0);
            $serviceId = (int) ($row['service_id'] ?? 0);

            if ($productId > 0 && isset($seenProducts[$productId])) {
                throw ValidationException::withMessages([
                    'opening_lines.'.$index.'.product_id' => 'That product is already on another opening.',
                ]);
            }

            if ($serviceId > 0 && isset($seenServices[$serviceId])) {
                throw ValidationException::withMessages([
                    'opening_lines.'.$index.'.service_id' => 'That service is already on another opening.',
                ]);
            }

            if ($productId > 0) {
                $seenProducts[$productId] = true;
            }

            if ($serviceId > 0) {
                $seenServices[$serviceId] = true;
            }

            $lines[] = $row;
        }

        return $lines;
    }

    /**
     * @return list<int>
     */
    private function openingIds(Request $request, int $takeoffId): array
    {
        $data = validator($request->all(), [
            'opening_ids' => ['nullable', 'array'],
            'opening_ids.*' => ['integer', Rule::exists(TakeoffOpening::class, 'id')->where('takeoff_id', $takeoffId)],
        ])->validate();

        return array_values(array_unique(array_map('intval', $data['opening_ids'] ?? [])));
    }

    /**
     * @param  list<int>  $openingIds
     */
    private function syncOpenings(SupplierQuotation $quotation, array $openingIds): void
    {
        $quotation->openings()->sync($openingIds);
    }

    private function blank(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
