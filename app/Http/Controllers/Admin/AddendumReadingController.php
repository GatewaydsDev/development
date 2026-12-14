<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\UserActivityLogger;
use App\Models\AddendumQuotationLink;
use App\Models\AddendumReading;
use App\Models\AddendumReadingForm;
use App\Models\AddendumReadingListing;
use App\Models\Lead;
use App\Models\LeadDetail;
use App\Models\Project;
use App\Models\ScannerSavedKeyword;
use App\Models\SupplierQuotation;
use App\Support\AddendumKeywordScan;
use App\Support\AddendumKeywords;
use App\Support\DrawingDescriptions;
use App\Support\ScannerViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AddendumReadingController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));

        $page = $this->listingQuery($request)
            ->select('id')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('document_name', 'like', "%{$search}%")
                        ->orWhere('source_url', 'like', "%{$search}%");
                });
            })
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();
        $ids = $page->getCollection()->pluck('id');
        $rows = (ScannerViews::available()
            ? AddendumReadingListing::query()
            : AddendumReading::query()->with('user:id,name'))
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
        $pagesSaved = AddendumReading::query()
            ->select(['id', 'saved_search'])
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (AddendumReading $reading): array => [
                $reading->id => $this->pagesSaved($reading->saved_search),
            ]);
        $linked = AddendumReading::query()
            ->whereIn('id', $ids)
            ->get(['id', 'project_id', 'lead_id'])
            ->keyBy('id');
        $projects = Project::query()
            ->whereIn('id', $linked->pluck('project_id')->filter()->unique())
            ->get(['id', 'name', 'project_number'])
            ->keyBy('id');
        $leads = Lead::query()
            ->whereIn('id', $linked->pluck('lead_id')->filter()->unique())
            ->get(['id', 'job_name', 'city'])
            ->keyBy('id');

        $readings = $page->through(function (AddendumReading|AddendumReadingListing $reading) use ($rows, $pagesSaved, $linked, $projects, $leads): array {
                $reading = $rows->get($reading->id) ?? $reading;
                $link = $linked->get($reading->id);
                $project = $link?->project_id ? $projects->get($link->project_id) : null;
                $lead = $project ? null : ($link?->lead_id ? $leads->get($link->lead_id) : null);
                $linkLabel = $project
                    ? trim(implode(' · ', array_filter([$project->project_number, $project->name])))
                    : ($lead ? trim(implode(' · ', array_filter([$lead->job_name, $lead->city]))) : 'None');

                return [
                'uuid' => $reading->uuid,
                'title' => $reading->title,
                'link_kind' => $project ? 'project' : ($lead ? 'lead' : 'none'),
                'link_label' => $linkLabel !== '' ? $linkLabel : 'None',
                'source_kind' => $reading->source_kind,
                'source_label' => $reading->source_kind === 'url'
                    ? (string) $reading->source_url
                    : (string) $reading->document_name,
                'keywords' => $reading->keywords ?? [],
                'match_count' => $reading instanceof AddendumReadingListing
                    ? (int) $reading->match_count
                    : count($reading->findings ?? []),
                'missing_count' => $reading instanceof AddendumReadingListing
                    ? (int) $reading->missing_count
                    : count($reading->missing ?? []),
                'pages_saved' => (int) ($pagesSaved[$reading->id] ?? 0),
                'author' => $reading instanceof AddendumReadingListing
                    ? $reading->author_name
                    : $reading->user?->name,
                'updated_at' => $reading->updated_at?->toDateTimeString(),
            ];
        });

        return Inertia::render('Admin/AddendumReadings/Index', [
            'filters' => ['search' => $search],
            'readings' => $readings,
            'scanner' => $this->scanner($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/AddendumReadings/Form', [
            'reading' => null,
            'scanner' => $this->scanner($request),
            'suggestedTitle' => $this->suggestedTitle($this->scannerKind($request)),
            'savedKeywords' => $this->savedKeywords($request),
            'leadSpecs' => $this->leadSpecifications($request->integer('lead') ?: null),
            ...$this->linkChoices(),
        ]);
    }

    public function store(Request $request, AddendumKeywordScan $scan): RedirectResponse|StreamedResponse
    {
        $data = $this->validated($request, true);
        $reading = new AddendumReading([
            'user_id' => $request->user()?->id,
            'kind' => $this->scannerKind($request),
            'title' => $data['title'],
        ]);

        return $this->finishReading($request, $scan, $data, $reading, true);
    }

    public function show(Request $request, AddendumReading $addendumReading, AddendumKeywordScan $scan): Response
    {
        $this->assertScanner($request, $addendumReading);
        $this->loadFromView($addendumReading);
        $scan->ensurePageImages($addendumReading);
        $canLink = $request->user()?->can('view-takeoff-pricing') === true;

        return Inertia::render('Admin/AddendumReadings/Show', [
            'reading' => $this->payload($addendumReading, true),
            'quotations' => $canLink ? $this->quotationChoices() : [],
            'links' => $this->savedLinks($addendumReading),
            'scanner' => $this->scanner($request),
        ]);
    }

    public function storeLinks(Request $request, AddendumReading $addendumReading): RedirectResponse
    {
        $this->assertScanner($request, $addendumReading);
        abort_unless($request->user()?->can('view-takeoff-pricing') === true, 403);

        $request->merge([
            'items' => collect($request->input('items', []))
                ->map(function (mixed $item): array {
                    $item = is_array($item) ? $item : [];

                    return [
                        'kind' => $item['kind'] ?? null,
                        'page' => $item['page'] ?? null,
                        'location' => mb_substr(trim((string) ($item['location'] ?? '')), 0, 255),
                        'keyword' => mb_substr(trim((string) ($item['keyword'] ?? '')), 0, 255),
                        'matched' => mb_substr(trim((string) ($item['matched'] ?? '')), 0, 255),
                        'excerpt' => mb_substr(trim((string) ($item['excerpt'] ?? '')), 0, 4000),
                    ];
                })
                ->filter(fn (array $item): bool => $item['excerpt'] !== '')
                ->values()
                ->all(),
        ]);

        $data = $request->validate([
            'supplier_quotation_id' => ['required', 'integer', 'exists:supplier_quotations,id'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.kind' => ['required', 'in:page,text'],
            'items.*.page' => ['nullable', 'integer', 'min:1'],
            'items.*.location' => ['required', 'string', 'max:255'],
            'items.*.keyword' => ['nullable', 'string', 'max:255'],
            'items.*.matched' => ['nullable', 'string', 'max:255'],
            'items.*.excerpt' => ['required', 'string', 'max:4000'],
        ]);

        $saved = 0;

        foreach ($data['items'] as $item) {
            $excerpt = mb_substr(trim($item['excerpt']), 0, 4000);
            $exists = AddendumQuotationLink::query()
                ->where('supplier_quotation_id', $data['supplier_quotation_id'])
                ->where('addendum_reading_id', $addendumReading->id)
                ->where('kind', $item['kind'])
                ->where('location', $item['location'])
                ->where('excerpt', $excerpt)
                ->exists();

            if ($exists || $excerpt === '') {
                continue;
            }

            AddendumQuotationLink::query()->create([
                'supplier_quotation_id' => $data['supplier_quotation_id'],
                'addendum_reading_id' => $addendumReading->id,
                'kind' => $item['kind'],
                'page' => $item['page'] ?? null,
                'location' => $item['location'],
                'keyword' => $item['keyword'] ?? null,
                'matched' => $item['matched'] ?? null,
                'excerpt' => $excerpt,
                'user_id' => $request->user()?->id,
            ]);
            $saved++;
        }

        return back()->with('success', $saved > 0 ? 'Saved to the supplier quotation.' : 'Those findings are already on that quotation.');
    }

    public function saveSearch(Request $request, AddendumReading $addendumReading): RedirectResponse
    {
        $this->assertScanner($request, $addendumReading);

        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:200'],
            'closed_keywords' => ['present', 'array', 'max:40'],
            'closed_keywords.*' => ['required', 'string', 'max:80'],
            'picked' => ['present', 'array', 'max:300'],
            'picked.*' => ['required', 'string', 'max:255'],
        ]);

        $addendumReading->update([
            'saved_search' => [
                'query' => trim((string) ($data['query'] ?? '')),
                'closed_keywords' => array_values($data['closed_keywords']),
                'picked' => array_values($data['picked']),
            ],
        ]);

        return redirect()
            ->route($this->scanner($request)['routes']['index'])
            ->with('success', 'Search saved. These findings will be here the next time you open it.');
    }

    public function updateSavedKeywords(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'words' => ['present', 'array', 'max:80'],
            'words.*' => ['required', 'string', 'max:80'],
        ]);

        $words = [];

        foreach ($data['words'] as $word) {
            $word = trim((string) preg_replace('/\s+/u', ' ', $word));

            if ($word === '') {
                continue;
            }

            $words[mb_strtolower($word)] = $word;
        }

        ScannerSavedKeyword::query()->updateOrCreate(
            [
                'user_id' => $request->user()?->id,
                'kind' => $this->scannerKind($request),
            ],
            ['words' => array_values($words)],
        );

        return back();
    }

    public function edit(Request $request, AddendumReading $addendumReading): Response
    {
        $this->assertScanner($request, $addendumReading);
        $this->loadFromView($addendumReading);

        return Inertia::render('Admin/AddendumReadings/Form', [
            'reading' => $this->payload($addendumReading),
            'scanner' => $this->scanner($request),
            'savedKeywords' => $this->savedKeywords($request),
            'leadSpecs' => $this->leadSpecifications($request->integer('lead') ?: $addendumReading->lead_id),
            ...$this->linkChoices($addendumReading),
        ]);
    }

    public function update(Request $request, AddendumReading $addendumReading, AddendumKeywordScan $scan): RedirectResponse|StreamedResponse
    {
        $this->assertScanner($request, $addendumReading);
        $data = $this->validated($request, false);

        return $this->finishReading($request, $scan, $data, $addendumReading, false);
    }

    public function destroy(Request $request, AddendumReading $addendumReading): RedirectResponse
    {
        $this->assertScanner($request, $addendumReading);
        $addendumReading->delete();

        return redirect()
            ->route($this->scanner($request)['routes']['index'])
            ->with('success', $this->scanner($request)['removed']);
    }

    public function document(Request $request, AddendumReading $addendumReading): StreamedResponse|BinaryFileResponse
    {
        $this->assertScanner($request, $addendumReading);
        $this->authorize('view', $addendumReading);
        app(UserActivityLogger::class)->logFileAccess($request->user(), $request, 'preview', $addendumReading);

        return $addendumReading->documentResponse();
    }

    public function page(Request $request, AddendumReading $addendumReading, int $page): StreamedResponse|BinaryFileResponse
    {
        $this->assertScanner($request, $addendumReading);
        $this->authorize('view', $addendumReading);
        $path = $addendumReading->previewDirectory().'/page-'.$page.'.jpg';
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);
        app(UserActivityLogger::class)->logFileAccess($request->user(), $request, 'preview', $addendumReading);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path, 'page-'.$page.'.jpg', [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="page-'.$page.'.jpg"',
        ]);
    }

    public function crop(Request $request, AddendumReading $addendumReading, int $crop): StreamedResponse|BinaryFileResponse
    {
        $this->assertScanner($request, $addendumReading);
        $this->authorize('view', $addendumReading);
        $path = $addendumReading->previewDirectory().'/crop-'.$crop.'.jpg';
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);
        app(UserActivityLogger::class)->logFileAccess(
            $request->user(),
            $request,
            $request->boolean('download') ? 'download' : 'preview',
            $addendumReading,
        );
        $name = 'drawing-section-'.($crop + 1).'.jpg';

        if ($request->boolean('download')) {
            return \Illuminate\Support\Facades\Storage::disk('local')->download($path, $name);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path, $name, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
        ]);
    }

    private function suggestedTitle(string $kind): string
    {
        $label = $kind === 'drawing' ? 'Drawing scan' : 'Addendum scan';
        $highest = 0;

        foreach (AddendumReading::query()->where('kind', $kind)->pluck('title') as $title) {
            if (preg_match('/^'.preg_quote($label, '/').'\s+(\d+)$/i', (string) $title, $match) === 1) {
                $highest = max($highest, (int) $match[1]);
            }
        }

        return $label.' '.($highest + 1);
    }

    private function scannerKind(Request $request): string
    {
        return str_starts_with((string) $request->route()?->getName(), 'admin.drawing-scans.')
            ? 'drawing'
            : 'addendum';
    }

    private function assertScanner(Request $request, AddendumReading $reading): void
    {
        abort_unless($reading->kind === $this->scannerKind($request), 404);
    }

    /**
     * @return array{title: string, listTitle: string, listDescription: string, documentLabel: string, documentHint: string, saved: string, removed: string, routes: array<string, string>}
     */
    private function scanner(Request $request): array
    {
        $drawing = $this->scannerKind($request) === 'drawing';
        $name = $drawing ? 'drawing-scans' : 'addendum-readings';

        return [
            'title' => $drawing ? 'Drawing Scanner' : 'Addendum Scanner',
            'listTitle' => 'Saved scans',
            'listDescription' => $drawing
                ? 'Scan a project drawing for the words that change the work.'
                : 'Scan an addendum for the words that change the base agreement.',
            'documentLabel' => $drawing ? 'Drawing file' : 'Addendum file',
            'documentHint' => $drawing
                ? 'Upload a PDF architectural or engineering drawing set.'
                : 'Upload the addendum or paste a public page address.',
            'accept' => $drawing ? '.pdf,application/pdf' : '.pdf,.txt,.doc,.docx,application/pdf',
            'readHint' => $drawing
                ? 'This reads the PDF, crops visual snapshots of matched keyword sections, and opens the results.'
                : 'This reads the file and opens the keyword results.',
            'crops' => $drawing,
            'requiresLink' => ! $drawing,
            'keywordGroups' => $drawing ? DrawingDescriptions::groups() : AddendumKeywords::groups(),
            'defaultKeywords' => $drawing ? [] : AddendumKeywords::defaults(),
            'saved' => $drawing ? 'Drawing scan saved.' : 'Addendum scan saved.',
            'removed' => $drawing ? 'Drawing scan removed.' : 'Addendum scan removed.',
            'routes' => [
                'index' => "admin.{$name}.index",
                'create' => "admin.{$name}.create",
                'store' => "admin.{$name}.store",
                'show' => "admin.{$name}.show",
                'edit' => "admin.{$name}.edit",
                'update' => "admin.{$name}.update",
                'destroy' => "admin.{$name}.destroy",
                'document' => "admin.{$name}.document",
                'page' => "admin.{$name}.page",
                'crop' => "admin.{$name}.crop",
                'savedKeywords' => "admin.{$name}.saved-keywords.update",
                'links' => "admin.{$name}.links.store",
                'search' => "admin.{$name}.search.store",
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function savedKeywords(Request $request): array
    {
        $kind = $this->scannerKind($request);
        $saved = ScannerSavedKeyword::query()
            ->where('user_id', $request->user()?->id)
            ->where('kind', $kind)
            ->first();

        if ($saved === null) {
            return $kind === 'addendum'
                ? AddendumKeywords::defaults()
                : ['door', 'frame', 'window'];
        }

        return array_values(array_filter(
            $saved->words ?? [],
            fn (mixed $word): bool => is_string($word) && trim($word) !== '',
        ));
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function quotationChoices(): array
    {
        if (ScannerViews::available()) {
            return \Illuminate\Support\Facades\DB::table('scanner_quotation_choices')
                ->orderByDesc('id')
                ->limit(80)
                ->get()
                ->map(function (object $quotation): array {
                    return [
                        'id' => (int) $quotation->id,
                        'label' => trim(implode(' · ', array_filter([
                            $quotation->quote_number ?: 'Quote',
                            $quotation->supplier_name,
                            $quotation->project_name,
                        ]))),
                    ];
                })
                ->all();
        }

        return SupplierQuotation::query()
            ->with('takeoff.project:id,name')
            ->latest('id')
            ->limit(80)
            ->get()
            ->map(function (SupplierQuotation $quotation): array {
                $project = $quotation->takeoff?->project?->name;
                $label = trim(implode(' · ', array_filter([
                    $quotation->quote_number ?: 'Quote',
                    $quotation->supplier_name,
                    $project,
                ])));

                return [
                    'id' => $quotation->id,
                    'label' => $label,
                ];
            })
            ->all();
    }

    /**
     * @return list<array{uuid: string, quotation: string, location: string, keyword: ?string, href: ?string, kind: ?string, page: ?int}>
     */
    private function savedLinks(AddendumReading $reading): array
    {
        if (ScannerViews::available()) {
            return \Illuminate\Support\Facades\DB::table('addendum_quotation_link_listing')
                ->where('addendum_reading_id', $reading->id)
                ->orderByDesc('id')
                ->get()
                ->map(function (object $link): array {
                    return [
                        'uuid' => $link->uuid,
                        'quotation' => trim(($link->quote_number ?: 'Quote').' · '.($link->supplier_name ?? '')),
                        'location' => $link->location,
                        'keyword' => $link->keyword,
                        'kind' => $link->kind,
                        'page' => $link->page ? (int) $link->page : null,
                        'href' => $link->quotation_uuid
                            ? route('admin.supplier-quotations.edit', $link->quotation_uuid)
                            : null,
                    ];
                })
                ->all();
        }

        return AddendumQuotationLink::query()
            ->where('addendum_reading_id', $reading->id)
            ->with('quotation:id,uuid,quote_number,supplier_name')
            ->latest()
            ->get()
            ->map(function (AddendumQuotationLink $link): array {
                $quotation = $link->quotation;

                return [
                    'uuid' => $link->uuid,
                    'quotation' => trim(($quotation?->quote_number ?: 'Quote').' · '.($quotation?->supplier_name ?? '')),
                    'location' => $link->location,
                    'keyword' => $link->keyword,
                    'kind' => $link->kind,
                    'page' => $link->page ? (int) $link->page : null,
                    'href' => $quotation ? route('admin.supplier-quotations.edit', $quotation) : null,
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $search
     */
    private function pagesSaved(?array $search): int
    {
        $picked = is_array($search['picked'] ?? null) ? $search['picked'] : [];

        return count(array_filter(
            $picked,
            fn (mixed $key): bool => is_string($key) && str_starts_with($key, 'page:'),
        ));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<AddendumReading>|\Illuminate\Database\Eloquent\Builder<AddendumReadingListing>
     */
    private function listingQuery(Request $request)
    {
        $kind = $this->scannerKind($request);

        if (ScannerViews::available()) {
            return AddendumReadingListing::query()->where('kind', $kind);
        }

        return AddendumReading::query()->where('kind', $kind)->with('user:id,name');
    }

    private function loadFromView(AddendumReading $reading): void
    {
        if (! ScannerViews::available()) {
            $reading->load('user:id,name');

            return;
        }

        $form = AddendumReadingForm::query()->find($reading->id);

        if ($form === null) {
            $reading->load('user:id,name');

            return;
        }

        $reading->forceFill([
            'title' => $form->title,
            'kind' => $form->kind,
            'source_kind' => $form->source_kind,
            'source_url' => $form->source_url,
            'document_path' => $form->document_path,
            'document_name' => $form->document_name,
            'keywords' => $form->keywords,
            'findings' => $form->findings,
            'counts' => $form->counts,
            'missing' => $form->missing,
            'page_count' => $form->page_count,
            'saved_search' => $form->saved_search,
            'project_id' => $form->project_id,
            'lead_id' => $form->lead_id,
            'updated_at' => $form->updated_at,
        ]);
        $reading->setAttribute('author_name', $form->author_name);
        $reading->syncOriginal();
    }

    /**
     * @return array{title: string, keywords: list<string>, project_id: ?int, lead_id: ?int}
     */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'keywords' => ['required', 'string', 'max:12000'],
            'source_url' => ['nullable', 'string', 'max:2000', 'url'],
            'document' => [$creating ? 'nullable' : 'nullable', 'file', 'mimes:pdf,txt,doc,docx', 'max:'.config('takeoffs.max_kilobytes')],
            'link_kind' => ['nullable', 'in:project,lead'],
            'link_id' => ['nullable', 'integer'],
        ]);

        $keywords = $this->keywords($data['keywords'], 200);

        if ($keywords === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'keywords' => 'Enter at least one keyword.',
            ]);
        }

        $hasFile = $request->file('document') instanceof UploadedFile;
        $hasUrl = filled($data['source_url'] ?? null);

        if ($this->scannerKind($request) === 'drawing' && $hasFile && strtolower((string) $request->file('document')?->getClientOriginalExtension()) !== 'pdf') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document' => 'Upload a PDF drawing set.',
            ]);
        }

        if ($creating && ! $hasFile && ! $hasUrl) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document' => 'Upload an addendum or paste a page address.',
            ]);
        }

        $projectId = null;
        $leadId = null;
        $linkId = isset($data['link_id']) ? (int) $data['link_id'] : 0;

        if (($data['link_kind'] ?? null) === 'project') {
            if ($linkId < 1 || ! Project::query()->whereKey($linkId)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'link_id' => 'Choose a project from the list.',
                ]);
            }

            $projectId = $linkId;
        }

        if (($data['link_kind'] ?? null) === 'lead') {
            if ($linkId < 1 || ! Lead::query()->whereKey($linkId)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'link_id' => 'Choose a lead from the list.',
                ]);
            }

            $leadId = $linkId;
        }

        return [
            'title' => trim($data['title']),
            'keywords' => $keywords,
            'project_id' => $projectId,
            'lead_id' => $leadId,
        ];
    }

    /**
     * @return list<string>
     */
    private function leadSpecifications(?int $leadId): array
    {
        if ($leadId === null || $leadId < 1) {
            return [];
        }

        $lead = Lead::query()
            ->select(['id', 'job_name', 'information', 'email_subject', 'message', 'notes', 'arrival_detail'])
            ->find($leadId);

        if ($lead === null) {
            return [];
        }

        $details = LeadDetail::query()
            ->where('lead_id', $lead->id)
            ->get(['label', 'value'])
            ->map(fn (LeadDetail $detail): string => trim($detail->label.' '.$detail->value))
            ->all();

        $text = implode("\n", array_filter([
            $lead->job_name,
            $lead->information,
            $lead->email_subject,
            $lead->message,
            $lead->notes,
            $lead->arrival_detail,
            ...$details,
        ]));

        return DrawingDescriptions::mentionedIn($text);
    }

    /**
     * @return array{projects: list<array{id: int, label: string}>, leads: list<array{id: int, label: string}>}
     */
    private function linkChoices(?AddendumReading $reading = null): array
    {
        $projects = Project::query()->orderBy('name')->limit(120)->get(['id', 'name', 'project_number']);

        if ($reading?->project_id && ! $projects->contains('id', $reading->project_id)) {
            $current = Project::query()->find($reading->project_id, ['id', 'name', 'project_number']);

            if ($current !== null) {
                $projects->prepend($current);
            }
        }

        $leads = Lead::query()->select(['id', 'job_name', 'city'])->orderByDesc('id')->limit(120)->get();

        if ($reading?->lead_id && ! $leads->contains('id', $reading->lead_id)) {
            $current = Lead::query()->find($reading->lead_id, ['id', 'job_name', 'city']);

            if ($current !== null) {
                $leads->prepend($current);
            }
        }

        return [
            'projects' => $projects->map(fn (Project $project): array => [
                'id' => (int) $project->id,
                'label' => trim(implode(' · ', array_filter([$project->project_number, $project->name]))),
            ])->values()->all(),
            'leads' => $leads->map(fn (Lead $lead): array => [
                'id' => (int) $lead->id,
                'label' => trim(implode(' · ', array_filter([$lead->job_name, $lead->city]))),
            ])->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $keywords
     * @return array{findings: list<array<string, string>>, counts: array<string, int>, missing: list<string>, page_count: int}
     */
    /**
     * @param  array{title: string, keywords: list<string>, project_id: int|null, lead_id: int|null}  $data
     */
    private function finishReading(Request $request, AddendumKeywordScan $scan, array $data, AddendumReading $reading, bool $creating): RedirectResponse|StreamedResponse
    {
        if (! str_contains((string) $request->header('Accept'), 'text/event-stream')) {
            return $this->persistReading($request, $scan, $data, $reading, $creating);
        }

        return response()->stream(function () use ($request, $scan, $data, $reading, $creating): void {
            @ini_set('zlib.output_compression', '0');
            @ini_set('implicit_flush', '1');

            try {
                $redirect = $this->persistReading($request, $scan, $data, $reading, $creating, function (int $percent, string $label): void {
                    $this->emitReadProgress($percent, $label);
                });
                $this->emitReadProgress(100, 'Please wait loading the file', true, null, $redirect->getTargetUrl());
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();
                $message = is_string($message) && $message !== '' ? $message : 'The file could not be read.';
                $this->emitReadProgress(100, $message, true, $message, null, true, $exception->errors());
            } catch (\Throwable $exception) {
                report($exception);
                $this->emitReadProgress(100, 'The file could not be read.', true, 'The file could not be read.', null, true);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * @param  array{title: string, keywords: list<string>, project_id: int|null, lead_id: int|null}  $data
     */
    private function persistReading(Request $request, AddendumKeywordScan $scan, array $data, AddendumReading $reading, bool $creating, ?callable $progress = null): RedirectResponse
    {
        $report = $progress ?? static function (int $percent, string $label): void {};
        $reading->title = $data['title'];
        $scanResult = $this->applySource($reading, $request, $scan, $data['keywords'], $creating, $data['title'], $report);
        $report(96, 'Saving the reading');
        $reading->fill([
            ...$scanResult,
            'keywords' => $data['keywords'],
            'project_id' => $data['project_id'],
            'lead_id' => $data['lead_id'],
        ]);
        $reading->save();
        $scan->ensurePageImages($reading, true);
        $report(99, 'Opening the reading');

        return redirect()
            ->route($this->scanner($request)['routes']['show'], $reading)
            ->with('success', $this->scanner($request)['saved']);
    }

    /**
     * @param  array<string, list<string>|string>  $errors
     */
    private function emitReadProgress(int $percent, string $label, bool $done = false, ?string $message = null, ?string $redirect = null, bool $error = false, array $errors = []): void
    {
        $payload = [
            'percent' => max(0, min(100, $percent)),
            'label' => $label,
            'done' => $done,
            'message' => $message,
            'redirect' => $redirect,
            'error' => $error,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE)."\n";
        echo ': '.str_repeat(' ', 2048)."\n\n";

        if (ob_get_level() > 0) {
            @ob_flush();
        }

        flush();
    }

    private function applySource(
        AddendumReading $reading,
        Request $request,
        AddendumKeywordScan $scan,
        array $keywords,
        bool $creating = true,
        ?string $title = null,
        ?callable $progress = null,
    ): array {
        $file = $request->file('document');
        $url = trim((string) $request->input('source_url'));

        if ($file instanceof UploadedFile) {
            $result = $reading->kind === 'drawing'
                ? $scan->scanDrawing($file, $keywords, $progress)
                : $scan->scanFile($file, $keywords, $title, $progress);
            $reading->storeDocument($file);

            return $result;
        }

        if ($url !== '') {
            $result = $scan->scanUrl($url, $keywords, $title, $progress);
            $reading->deleteStoredDocument();
            $reading->source_kind = 'url';
            $reading->source_url = $url;

            return $result;
        }

        if ($creating || ($reading->source_kind === 'file' && blank($reading->document_path)) || ($reading->source_kind === 'url' && blank($reading->source_url))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document' => 'Upload an addendum or paste a page address.',
            ]);
        }

        if ($reading->source_kind === 'url') {
            return $scan->scanUrl((string) $reading->source_url, $keywords, $title, $progress);
        }

        $path = $reading->document_path;
        $absolute = $path ? \Illuminate\Support\Facades\Storage::disk('local')->path($path) : '';

        if ($absolute === '' || ! is_file($absolute)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document' => 'The saved file is no longer available. Upload it again.',
            ]);
        }

        $uploaded = new UploadedFile(
            $absolute,
            (string) ($reading->document_name ?: basename($absolute)),
            null,
            null,
            true,
        );

        return $reading->kind === 'drawing'
            ? $scan->scanDrawing($uploaded, $keywords, $progress)
            : $scan->scanFile($uploaded, $keywords, $title, $progress);
    }

    /**
     * @return list<string>
     */
    private function keywords(string $raw, int $limit = 12): array
    {
        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];
        $keywords = [];

        foreach ($parts as $part) {
            $keyword = trim($part);

            if ($keyword === '' || in_array(mb_strtolower($keyword), array_map('mb_strtolower', $keywords), true)) {
                continue;
            }

            $keywords[] = mb_substr($keyword, 0, 80);

            if (count($keywords) >= $limit) {
                break;
            }
        }

        return $keywords;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AddendumReading $reading, bool $withPreviews = false): array
    {
        return [
            'uuid' => $reading->uuid,
            'title' => $reading->title,
            'source_kind' => $reading->source_kind,
            'source_url' => $reading->source_url,
            'document_name' => $reading->document_name,
            'keywords' => $reading->keywords,
            'findings' => $withPreviews ? $this->findingsWithCrops($reading) : $reading->findings,
            'counts' => $reading->counts,
            'missing' => $reading->missing,
            'page_count' => $reading->page_count,
            'saved_search' => $reading->saved_search,
            'project_id' => $reading->project_id ? (int) $reading->project_id : null,
            'lead_id' => $reading->lead_id ? (int) $reading->lead_id : null,
            'author' => $reading->getAttribute('author_name') ?? $reading->user?->name,
            'updated_at' => $reading->updated_at?->toDateTimeString(),
            'previews' => $withPreviews ? $this->previews($reading) : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findingsWithCrops(AddendumReading $reading): array
    {
        $findings = $reading->findings ?? [];

        if ($reading->kind !== 'drawing') {
            return $findings;
        }

        foreach ($findings as $index => $finding) {
            $path = $reading->previewDirectory().'/crop-'.$index.'.jpg';
            $image = \Illuminate\Support\Facades\Storage::disk('local')->exists($path)
                ? route('admin.drawing-scans.crop', [$reading, $index], false)
                : null;
            $findings[$index]['image'] = $image;
            $findings[$index]['download'] = $image ? $image.'?download=1' : null;
        }

        return $findings;
    }

    /**
     * @return list<array{page: ?int, location: string, image: ?string, sections: list<array{keyword: string, matched: string, text: string}>}>
     */
    private function previews(AddendumReading $reading): array
    {
        $blocks = [];

        foreach ($reading->findings ?? [] as $finding) {
            $page = (int) ($finding['page'] ?? 0);

            if ($page < 1 && preg_match('/\bPage\s+(\d+)\b/i', (string) ($finding['location'] ?? ''), $match)) {
                $page = (int) $match[1];
            }

            $key = $page > 0 ? 'page-'.$page : 'text-'.md5((string) ($finding['location'] ?? ''));

            if (! isset($blocks[$key])) {
                $image = null;
                $stored = $reading->previewDirectory().'/page-'.$page.'.jpg';

                if ($page > 0 && \Illuminate\Support\Facades\Storage::disk('local')->exists($stored)) {
                    $image = route($reading->kind === 'drawing' ? 'admin.drawing-scans.page' : 'admin.addendum-readings.page', [$reading, $page], false);
                }

                $marks = [];
                $markPath = $reading->previewDirectory().'/page-'.$page.'.json';

                if ($page > 0 && \Illuminate\Support\Facades\Storage::disk('local')->exists($markPath)) {
                    $decoded = json_decode((string) \Illuminate\Support\Facades\Storage::disk('local')->get($markPath), true);
                    $marks = is_array($decoded) ? $decoded : [];
                }

                $blocks[$key] = [
                    'page' => $page > 0 ? $page : null,
                    'location' => (string) ($finding['location'] ?? ''),
                    'image' => $image,
                    'marks' => $marks,
                    'sections' => [],
                    'seen' => [],
                ];
            }

            $text = trim((string) ($finding['section'] ?? $finding['quote'] ?? ''));
            $seen = mb_strtolower(mb_substr($text, 0, 160));

            if ($text !== '' && ! isset($blocks[$key]['seen'][$seen])) {
                $blocks[$key]['seen'][$seen] = true;
                $blocks[$key]['sections'][] = [
                    'keyword' => (string) ($finding['keyword'] ?? ''),
                    'matched' => (string) ($finding['matched'] ?? ''),
                    'text' => $text,
                ];
            }
        }

        return array_values(array_map(function (array $block): array {
            unset($block['seen']);

            return $block;
        }, $blocks));
    }
}
