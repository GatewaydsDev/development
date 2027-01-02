<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProjectTrackerRequest;
use App\Models\Bid;
use App\Models\ClientCompany;
use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Contractor;
use App\Models\EmployeePayRate;
use App\Models\PricingClass;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectAddendum;
use App\Models\ProjectBidDate;
use App\Models\ProjectPrice;
use App\Models\ProjectPriority;
use App\Models\ProjectRevision;
use App\Models\ProjectScope;
use App\Models\ProjectScopeType;
use App\Models\ProjectStatus;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\Skill;
use App\Models\TakeoffOpening;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\UserActivityLogger;
use App\Support\AddendumDocumentReader;
use App\Support\BidAccess;
use App\Support\BidApplicationText;
use App\Support\ClientCompanyTeam;
use App\Support\InstallationEstimateCalculator;
use App\Support\InstallationEstimateSync;
use App\Support\NdaAccess;
use App\Support\PostalCode;
use App\Support\ProjectAccess;
use App\Support\ProjectDocument;
use App\Support\ProjectListDocument;
use App\Support\ProjectListVersion;
use App\Support\ProjectTracker;
use App\Support\StateInitials;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeProjectView($request);

        $search = (string) $request->query('search', '');
        $status = (int) $request->query('status', 0);
        $manager = (int) $request->query('project_manager', 0);
        $highlight = (string) $request->query('highlight', '');
        $user = $request->user();
        $perPage = $this->projectsPerPage($request);

        return Inertia::render('Admin/Projects/Index', [
            'filters' => [
                'search' => $search,
                'status' => $status > 0 ? (string) $status : '',
                'project_manager' => $manager > 0 ? (string) $manager : '',
                'highlight' => $highlight !== '' ? $highlight : null,
                'per_page' => $perPage,
            ],
            'options' => $this->options($user),
            'summary' => $this->projectListSummary($request),
            'projects' => $this->projectListingQuery($request)
                ->when($highlight !== '', function ($query) use ($highlight): void {
                    $query->orderByRaw('CASE WHEN uuid = ? THEN 0 ELSE 1 END', [$highlight]);
                })
                ->latest()
                ->paginate($perPage)
                ->withQueryString()
                ->through(fn (Project $project): array => $this->projectPayload($project, $user, summary: true)),
            'listVersion' => ProjectListVersion::current(),
        ]);
    }

    private function projectsPerPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 10);

        return in_array($perPage, [5, 10, 25, 50], true) ? $perPage : 10;
    }

    public function version(Request $request): JsonResponse
    {
        $this->authorizeProjectView($request);

        return response()->json([
            'version' => ProjectListVersion::current(),
        ]);
    }

    public function print(Request $request): HttpResponse
    {
        $this->authorizeProjectView($request);

        return $this->listDocument($request)->printResponse('admin.projects.list');
    }

    public function exportPdf(Request $request): HttpResponse
    {
        $this->authorizeProjectView($request);

        return $this->listDocument($request)->pdfResponse();
    }

    public function exportWord(Request $request): BinaryFileResponse
    {
        $this->authorizeProjectView($request);

        return $this->listDocument($request)->wordResponse();
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorizeProjectView($request);

        return $this->listDocument($request)->csvResponse();
    }

    public function printProject(Request $request, Project $project): HttpResponse
    {
        $this->authorizeProjectView($request);
        $this->authorizeProjectOpen($request, $project);

        return ProjectDocument::for($project, $request->user())->printResponse('admin.projects.document');
    }

    public function exportProjectPdf(Request $request, Project $project): HttpResponse
    {
        $this->authorizeProjectView($request);
        $this->authorizeProjectOpen($request, $project);

        return ProjectDocument::for($project, $request->user())->pdfResponse();
    }

    public function exportProjectWord(Request $request, Project $project): BinaryFileResponse
    {
        $this->authorizeProjectView($request);
        $this->authorizeProjectOpen($request, $project);

        return ProjectDocument::for($project, $request->user())->wordResponse();
    }

    public function create(Request $request): Response
    {
        abort_unless(ProjectAccess::canCreate($request->user()), 403);

        return Inertia::render('Admin/Projects/Create', [
            'options' => $this->options($request->user()),
            'can' => $this->capabilities($request->user()),
        ]);
    }

    public function nameAvailability(Request $request): JsonResponse
    {
        abort_unless(
            ProjectAccess::canCreate($request->user()) || ProjectAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer', Rule::exists(Project::class, 'id')],
        ]);

        $name = trim((string) ($validated['name'] ?? ''));

        if ($name === '') {
            return response()->json(['available' => true]);
        }

        return response()->json([
            'available' => ! $this->projectNameExists($name, $validated['project_id'] ?? null),
        ]);
    }

    public function storeCompanyUser(Request $request, ContactCompany $company): RedirectResponse
    {
        abort_unless(
            ProjectAccess::canViewCompanies($request->user())
            && (ProjectAccess::canCreate($request->user()) || ProjectAccess::canUpdate($request->user())),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'level' => ['required', 'string', Rule::in(UserLevel::clientNames())],
        ]);

        $client = ClientCompany::query()->firstOrCreate(
            ['contact_company_id' => $company->id],
            ['name' => $company->name],
        );

        $result = ClientCompanyTeam::add(
            $client,
            $validated['name'],
            $validated['email'],
            false,
            false,
            true,
            [],
            $request->user(),
            UserLevel::clientLevel($validated['level']),
        );

        return back()->with('success', $result['created'] && ! $result['mailed']
            ? 'User added, but the setup email could not be sent.'
            : 'User added.');
    }

    public function destroyCompanyUser(Request $request, ContactCompany $company, User $user): RedirectResponse
    {
        abort_unless(
            ProjectAccess::canCreate($request->user()) || ProjectAccess::canUpdate($request->user()),
            403,
        );

        $client = ClientCompany::query()->where('contact_company_id', $company->id)->first();
        abort_unless($client && $client->users()->whereKey($user->id)->exists(), 404);

        ClientCompanyTeam::remove($client, $user);

        return back()->with('success', 'User removed.');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ProjectAccess::canCreate($request->user()), 403);

        $validated = $this->validatedProject($request);

        $project = DB::transaction(function () use ($request, $validated): Project {
            $project = Project::create([
                ...$this->projectAttributes($request, $validated),
                'created_by' => $request->user()->id,
            ]);

            $this->syncProjectRelations($request, $project, $validated);
            $this->syncPrices($project, $validated);
            $this->syncInstallationEstimates($request, $project, $validated);
            $this->syncNda($request, $project, $validated);

            return $project;
        });

        return redirect()
            ->route('admin.projects.index', ['highlight' => $project->uuid])
            ->with('success', 'Project created successfully.');
    }

    public function quickStore(Request $request): RedirectResponse
    {
        abort_unless(ProjectAccess::canCreate($request->user()), 403);

        StateInitials::prepare($request, 'site_state');
        PostalCode::prepare($request, 'site_postal_code');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->uniqueProjectNameRule()],
            'site_address_line_1' => ['nullable', 'string', 'max:255'],
            'site_city' => ['nullable', 'string', 'max:255'],
            'site_state' => StateInitials::optionalRules(),
            'site_postal_code' => PostalCode::optionalRules(),
            'contractor_id' => ['nullable', 'integer', Rule::exists(Contractor::class, 'id')],
            'contractor_name' => ['nullable', 'string', 'max:255'],
            'contractor_role' => ['nullable', 'string', Rule::in(Contractor::ROLES)],
            'price_label' => ['nullable', 'string', 'max:255'],
            'price_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
        ]);

        $priceLabel = trim((string) ($validated['price_label'] ?? ''));
        $priceAmount = $validated['price_amount'] ?? null;
        $hasPriceLabel = $priceLabel !== '';
        $hasPriceAmount = $priceAmount !== null && $priceAmount !== '';

        if ($hasPriceLabel xor $hasPriceAmount) {
            throw ValidationException::withMessages([
                'price_label' => 'Enter what this price covers and the amount.',
                'price_amount' => 'Enter what this price covers and the amount.',
            ]);
        }

        if (($hasPriceLabel || $hasPriceAmount) && ! ProjectAccess::canViewPrices($request->user())) {
            throw ValidationException::withMessages([
                'price_label' => 'You cannot add a project price from here.',
            ]);
        }

        $statusId = ProjectStatus::defaultId();

        if ($statusId === null) {
            throw ValidationException::withMessages([
                'name' => 'Add a project status before creating a project.',
            ]);
        }

        DB::transaction(function () use ($request, $validated, $statusId, $priceLabel, $priceAmount, $hasPriceLabel): void {
            $project = Project::create([
                'name' => trim($validated['name']),
                'project_status_id' => $statusId,
                'priority' => 'normal',
                'site_address_line_1' => $validated['site_address_line_1'] ?? null,
                'site_city' => $validated['site_city'] ?? null,
                'site_state' => $validated['site_state'] ?? null,
                'site_postal_code' => $validated['site_postal_code'] ?? null,
                'site_country' => filled($validated['site_city'] ?? null) || filled($validated['site_state'] ?? null)
                    ? 'United States'
                    : null,
                'created_by' => $request->user()->id,
                'is_nda' => NdaAccess::houseIsNda(),
            ]);

            $contractorId = $this->quickContractorId($validated);

            if ($contractorId !== null) {
                $project->contractors()->sync([$contractorId]);
            }

            if ($hasPriceLabel) {
                $project->prices()->create([
                    'label' => $priceLabel,
                    'amount' => $priceAmount,
                    'sort_order' => 0,
                ]);
            }
        });

        return back()->with('success', 'Project saved. It is selected for this form.');
    }

    public function show(Request $request, Project $project): Response
    {
        $this->authorizeProjectView($request);
        $this->authorizeProjectOpen($request, $project);
        NdaAccess::logView($request->user(), $request, $project);

        $project->load([
            'assignee:id,name',
            'accessUsers.level:id,name',
            'creator:id,name',
            'contractors.contacts',
            'contactCompanies.headquarters',
            'scopes.product',
            'scopes.service',
            'revisions.user:id,name',
            'bidDates.user:id,name',
            'addendums.user:id,name',
            'prices',
            'status',
            'clientCompany.users',
        ]);

        return Inertia::render('Admin/Projects/Show', [
            'clientCompany' => $project->clientCompany ? [
                'uuid' => $project->clientCompany->uuid,
                'name' => $project->clientCompany->name,
                'company_type' => $project->clientCompany->company_type ?: 'client',
                'portal_enabled' => (bool) ($project->clientCompany->portal_enabled ?? true),
                'members' => $project->clientCompany->users
                    ->sortByDesc(fn (User $member) => (int) $member->pivot->is_master)
                    ->map(fn (User $member): array => [
                        'uuid' => $member->uuid,
                        'name' => $member->name,
                        'email' => $member->email,
                        'role' => $member->pivot->is_master
                            ? 'master'
                            : ($member->hasPermission('manage-client-team') ? 'manager' : 'viewer'),
                        'last_login_at' => $member->last_login_at?->toDateTimeString(),
                    ])
                    ->values()
                    ->all(),
            ] : null,
            'clientCompanies' => ClientCompany::query()->orderBy('name')->get(['uuid', 'name'])->all(),
            'project' => $this->projectPayload($project, $request->user()),
            'options' => $this->options($request->user(), $project),
            'can' => $this->capabilities($request->user()),
        ]);
    }

    public function edit(Request $request, Project $project): Response
    {
        abort_unless(ProjectAccess::canUpdate($request->user()), 403);
        $this->authorizeProjectOpen($request, $project);

        $project->load([
            'assignee:id,name',
            'accessUsers.level:id,name',
            'contractors.contacts',
            'contactCompanies.headquarters',
            'scopes.product',
            'scopes.service',
            'revisions.user:id,name',
            'bidDates.user:id,name',
            'addendums.user:id,name',
            'prices',
            'status',
            'pricingClass',
            'costItems',
            'paymentMilestones',
            'references',
            'statusUpdates.user:id,name',
        ]);

        return Inertia::render('Admin/Projects/Edit', [
            'project' => $this->projectPayload($project, $request->user()),
            'options' => $this->options($request->user(), $project),
            'can' => $this->capabilities($request->user()),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        abort_unless(ProjectAccess::canUpdate($request->user()), 403);
        $this->authorizeProjectOpen($request, $project);

        $request->merge(UpdateProjectTrackerRequest::normalized($request->all()));

        $validated = [
            ...$this->validatedProject($request, $project),
            ...$request->validate(app(UpdateProjectTrackerRequest::class)->rules()),
        ];

        if (
            filled($validated['lead_time_weeks_min'] ?? null)
            && filled($validated['lead_time_weeks_max'] ?? null)
            && (int) $validated['lead_time_weeks_max'] < (int) $validated['lead_time_weeks_min']
        ) {
            throw ValidationException::withMessages([
                'lead_time_weeks_max' => 'Maximum lead time must be greater than or equal to the minimum.',
            ]);
        }

        DB::transaction(function () use ($request, $project, $validated): void {
            $project->fill([
                ...$this->projectAttributes($request, $validated),
                ...ProjectTracker::attributes($validated),
            ]);
            $project->save();

            $this->syncProjectRelations($request, $project, $validated);
            $this->syncPrices($project, $validated);
            $this->syncInstallationEstimates($request, $project, $validated);
            ProjectTracker::sync($project, $validated, $request->user());
            $this->syncNda($request, $project, $validated, inherit: false);
        });

        return redirect()
            ->route('admin.projects.index', ['highlight' => $project->uuid])
            ->with('success', 'Project updated successfully.');
    }

    public function updateProjectManager(Request $request, Project $project): RedirectResponse
    {
        abort_unless(ProjectAccess::canUpdate($request->user()), 403);
        $this->authorizeProjectOpen($request, $project);

        $validated = $request->validate([
            'project_manager_id' => $this->projectManagerRules(),
        ]);

        $project->update([
            'project_manager_id' => $validated['project_manager_id'] ?? null,
        ]);

        return back()->with('success', 'Project manager updated.');
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        abort_unless(ProjectAccess::canDelete($request->user()), 403);
        $this->authorizeProjectOpen($request, $project);

        $project->delete();

        return redirect()
            ->route('admin.projects.index')
            ->with('success', 'Project removed successfully.');
    }

    public function readAddendum(Request $request): JsonResponse
    {
        abort_unless(ProjectAccess::canViewAddendums($request->user()), 403);
        abort_unless(
            ProjectAccess::canCreate($request->user()) || ProjectAccess::canUpdate($request->user()),
            403,
        );

        if ($request->exists('text')) {
            $data = $request->validate([
                'text' => ['present', 'string', 'max:20000'],
                'filename' => ['nullable', 'string', 'max:255'],
            ]);
            $text = $data['text'];

            return response()->json([
                ...AddendumDocumentReader::fromText($text, (string) ($data['filename'] ?? '')),
                'readable' => trim($text) !== '',
            ]);
        }

        $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,csv,png,jpg,jpeg,webp,txt', 'max:20480'],
        ]);

        return response()->json(AddendumDocumentReader::read($request->file('document')));
    }

    public function addendumDocument(Request $request, Project $project, string $addendum): BinaryFileResponse|StreamedResponse
    {
        $this->authorizeProjectOpen($request, $project);
        abort_unless(
            ProjectAccess::canView($request->user()) && ProjectAccess::canViewAddendums($request->user()),
            403,
        );

        $record = $project->addendums()->where('uuid', $addendum)->firstOrFail();
        $this->authorize('view', $record);
        app(UserActivityLogger::class)->logFileAccess($request->user(), $request, 'preview', $record);

        return $record->documentResponse();
    }

    public function storeStatus(Request $request): RedirectResponse
    {
        abort_unless(
            ProjectAccess::canCreate($request->user()) || ProjectAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = ProjectStatus::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Status already exists.');
        }

        ProjectStatus::create(['name' => $name]);

        return back()->with('success', 'Status added successfully.');
    }

    public function storePriority(Request $request): RedirectResponse
    {
        abort_unless(
            ProjectAccess::canCreate($request->user()) || ProjectAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = ProjectPriority::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Priority already exists.');
        }

        ProjectPriority::create(['name' => $name]);

        return back()->with('success', 'Priority added successfully.');
    }

    public function storeScopeType(Request $request): RedirectResponse
    {
        abort_unless(
            ProjectAccess::canCreate($request->user())
                || ProjectAccess::canUpdate($request->user())
                || BidAccess::canCreate($request->user())
                || BidAccess::canUpdate($request->user()),
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $existing = ProjectScopeType::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return back()->with('success', 'Scope type already exists.');
        }

        ProjectScopeType::create(['name' => $name]);

        return back()->with('success', 'Scope type added successfully.');
    }

    private function authorizeProjectView(Request $request): void
    {
        abort_unless(ProjectAccess::canView($request->user()), 403);
    }

    private function authorizeProjectOpen(Request $request, Project $project): void
    {
        abort_unless($request->user() instanceof User, 403);
        $this->authorize('open', $project);
    }

    public function projectListingQuery(Request $request): Builder
    {
        $search = (string) $request->query('search', '');
        $status = (int) $request->query('status', 0);
        $manager = (int) $request->query('project_manager', 0);
        $user = $request->user();

        return Project::query()
            ->when($user, fn (Builder $query) => ProjectAccess::limitToAccessible($query, $user))
            ->with([
                'assignee:id,name',
                'projectManager:id,name',
                'contractors.contacts',
                'contactCompanies.headquarters',
                'scopes.product',
                'scopes.service',
                'revisions',
                'bidDates.user:id,name',
                'addendums',
                'status',
                'quotations' => fn ($query) => $query
                    ->select('id', 'uuid', 'project_id', 'quotation_number', 'title', 'status')
                    ->latest('id'),
                'bids' => fn ($query) => $query
                    ->latest('id')
                    ->with(['scopes.title', 'stages.type']),
                'takeoffs' => fn ($query) => $query
                    ->select('id', 'uuid', 'project_id', 'title', 'status')
                    ->latest('id'),
                'workSchedules' => fn ($query) => $query
                    ->select('id', 'uuid', 'project_id', 'starts_on', 'ends_on', 'status')
                    ->withCount('employees')
                    ->latest('id'),
            ])
            ->select('projects.*')
            ->withCount('bids')
            ->addSelect([
                'latest_bid_id' => Bid::query()
                    ->select('id')
                    ->whereColumn('project_id', 'projects.id')
                    ->latest('id')
                    ->limit(1),
                'latest_bid_uuid' => Bid::query()
                    ->select('uuid')
                    ->whereColumn('project_id', 'projects.id')
                    ->latest('id')
                    ->limit(1),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('project_number', 'like', "%{$search}%")
                        ->orWhereHas('contractors', function ($query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhereHas('contacts', function ($query) use ($search): void {
                                    $query
                                        ->where('name', 'like', "%{$search}%")
                                        ->orWhere('email', 'like', "%{$search}%")
                                        ->orWhere('phone_number', 'like', "%{$search}%");
                                });
                        })
                        ->orWhereHas('projectManager', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($status > 0, fn ($query) => $query->where('project_status_id', $status))
            ->when($manager > 0, fn ($query) => $query->where('project_manager_id', $manager));
    }

    /**
     * @return array{total: int, amount: string|null, in_quotation: int, in_bid: int, in_takeoff: int, to_bid: int, to_bid_amount: string|null, won: int, won_amount: string|null, lost: int, lost_amount: string|null}
     */
    private function projectListSummary(Request $request): array
    {
        $projects = $this->projectListingQuery($request)->reorder();
        $ids = (clone $projects)->pluck('projects.id');
        $outcomes = $this->projectBidOutcomes($ids);
        $summary = [
            'total' => $ids->count(),
            'amount' => null,
            'in_quotation' => (clone $projects)->whereHas('quotations')->count(),
            'in_bid' => (clone $projects)->whereHas('bids')->count(),
            'in_takeoff' => (clone $projects)->whereHas('takeoffs')->count(),
            'to_bid' => count($outcomes['to_bid']),
            'to_bid_amount' => null,
            'won' => count($outcomes['won']),
            'won_amount' => null,
            'lost' => count($outcomes['lost']),
            'lost_amount' => null,
        ];

        if (! ProjectAccess::canViewSensitiveFields($request->user())) {
            return $summary;
        }

        $amounts = $this->projectAmounts($ids);
        $summary['amount'] = $this->summaryMoney(array_sum($amounts));
        $summary['to_bid_amount'] = $this->summaryMoney($this->outcomeMoney($outcomes['to_bid'], $amounts, false));
        $summary['won_amount'] = $this->summaryMoney($this->outcomeMoney($outcomes['won'], $amounts, true));
        $summary['lost_amount'] = $this->summaryMoney($this->outcomeMoney($outcomes['lost'], $amounts, true));

        return $summary;
    }

    /**
     * @param  Collection<int, int>|array<int, int>  $ids
     * @return array{to_bid: list<array{id: int, bid_total: float|null}>, won: list<array{id: int, bid_total: float|null}>, lost: list<array{id: int, bid_total: float|null}>}
     */
    private function projectBidOutcomes($ids): array
    {
        $groups = [
            'to_bid' => [],
            'won' => [],
            'lost' => [],
        ];

        if ($ids->isEmpty()) {
            return $groups;
        }

        $projects = Project::query()
            ->whereIn('id', $ids)
            ->with('status:id,name,slug')
            ->get(['id', 'project_status_id']);
        $latestBids = Bid::query()
            ->whereIn('project_id', $ids)
            ->with(['stages.type', 'scopes.products'])
            ->orderByDesc('id')
            ->get()
            ->unique('project_id')
            ->keyBy('project_id');

        foreach ($projects as $project) {
            $bid = $latestBids->get($project->id);
            $stage = $bid?->stages->last()?->type?->name;
            $mark = strtolower(trim(implode(' ', array_filter([
                $project->status?->name,
                $project->status?->slug,
                $stage,
            ]))));
            $bucket = null;

            if (preg_match('/\blost\b/', $mark) === 1) {
                $bucket = 'lost';
            } elseif (preg_match('/\bwon\b/', $mark) === 1) {
                $bucket = 'won';
            } elseif ($bid === null) {
                $bucket = 'to_bid';
            }

            if ($bucket === null) {
                continue;
            }

            $groups[$bucket][] = [
                'id' => $project->id,
                'bid_total' => $bid === null ? null : $bid->latestTotal(),
            ];
        }

        return $groups;
    }

    /**
     * @param  Collection<int, int>|array<int, int>  $ids
     * @return array<int, float>
     */
    private function projectAmounts($ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        $priceTotals = ProjectPrice::query()
            ->whereIn('project_id', $ids)
            ->selectRaw('project_id, SUM(amount) as total')
            ->groupBy('project_id')
            ->pluck('total', 'project_id');
        $budgets = Project::query()->whereIn('id', $ids)->pluck('budget_amount', 'id');
        $amounts = [];

        foreach ($ids as $id) {
            $key = (int) $id;
            $amounts[$key] = $priceTotals->has($key) || $priceTotals->has((string) $key)
                ? (float) ($priceTotals[$key] ?? $priceTotals[(string) $key])
                : (float) ($budgets[$key] ?? $budgets[(string) $key] ?? 0);
        }

        return $amounts;
    }

    /**
     * @param  list<array{id: int, bid_total: float|null}>  $rows
     * @param  array<int, float>  $amounts
     */
    private function outcomeMoney(array $rows, array $amounts, bool $preferBid): float
    {
        return round(array_sum(array_map(function (array $row) use ($amounts, $preferBid): float {
            $bidTotal = (float) ($row['bid_total'] ?? 0);

            if ($preferBid && $bidTotal > 0) {
                return $bidTotal;
            }

            return (float) ($amounts[$row['id']] ?? 0);
        }, $rows)), 2);
    }

    private function summaryMoney(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    private function listDocument(Request $request): ProjectListDocument
    {
        $statusId = (int) $request->query('status', 0);
        $status = $statusId > 0 ? ProjectStatus::query()->find($statusId) : null;

        return new ProjectListDocument(
            projects: $this->projectListingQuery($request)->latest()->get(),
            company: Company::query()->where('is_active', true)->latest()->first(),
            user: $request->user(),
            search: (string) $request->query('search', ''),
            statusId: $statusId > 0 ? $statusId : null,
            statusName: $status?->name,
        );
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return list<mixed>
     */
    private function projectManagerRules(): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists(User::class, 'id')->where(
                fn ($query) => $query->whereIn('id', User::query()->projectManagers()->select('users.id')),
            ),
        ];
    }

    public function validatedProject(Request $request, ?Project $project = null): array
    {
        $user = $request->user();
        $isProjectManager = $user->hasUserLevel(UserLevel::PROJECT_MANAGER);
        $this->dropHiddenProjectSections($request, $user);
        NdaAccess::prepare($request);

        StateInitials::prepare($request, 'site_state');
        PostalCode::prepare($request, 'site_postal_code');

        $rules = [
            'status_id' => ['required', 'integer', Rule::exists(ProjectStatus::class, 'id')],
            'priority' => ['required', 'string', 'max:255', Rule::exists(ProjectPriority::class, 'slug')],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists(User::class, 'id')->where(fn ($query) => $query->whereIn('id', User::query()->superAdministrators()->select('users.id')))],
            'project_manager_id' => ['sometimes', ...$this->projectManagerRules()],
            'access_user_ids' => ['sometimes', 'array'],
            'access_user_ids.*' => ['integer', 'distinct', Rule::exists(User::class, 'id')],
            'estimated_start_date' => ['nullable', 'date'],
            'estimated_end_date' => ['nullable', 'date', 'after_or_equal:estimated_start_date'],
            'completed_at' => ['nullable', 'date'],
            'public_notes' => ['nullable', 'string', 'max:60000'],
            ...NdaAccess::rules(),
        ];

        if (! $isProjectManager) {
            $rules = [
                ...$rules,
                'name' => ['required', 'string', 'max:255', $this->uniqueProjectNameRule($project)],
                'project_number' => ['nullable', 'string', 'max:255', $this->uniqueProjectNumberRule($project)],
                'site_address_line_1' => ['nullable', 'string', 'max:255'],
                'site_address_line_2' => ['nullable', 'string', 'max:255'],
                'site_city' => ['nullable', 'string', 'max:255'],
                'site_state' => StateInitials::optionalRules(),
                'site_postal_code' => PostalCode::optionalRules(),
                'site_country' => ['nullable', 'string', 'max:255'],
                'contractors' => ['array'],
                'company_uuids' => ['nullable', 'array'],
                'company_uuids.*' => ['string', Rule::exists(ContactCompany::class, 'uuid')->whereNull('deleted_at')],
                'contractors.*.contractor_id' => [
                    'nullable',
                    'integer',
                    'distinct',
                    Rule::exists(Contractor::class, 'id'),
                ],
                'contractors.*.company_name' => ['nullable', 'string', 'max:255'],
                'contractors.*.contact_name' => ['nullable', 'string', 'max:255'],
                'contractors.*.email' => ['nullable', 'email', 'max:255'],
                'contractors.*.phone_number' => ['nullable', 'string', 'max:50'],
                'scopes' => ['array'],
                'scopes.*.type' => [
                    'required',
                    'string',
                    'distinct',
                    Rule::exists(ProjectScopeType::class, 'slug'),
                ],
                'scopes.*.product_id' => [
                    'nullable',
                    'integer',
                    Rule::exists(Product::class, 'id'),
                ],
                'scopes.*.service_id' => [
                    'nullable',
                    'integer',
                    Rule::exists(Service::class, 'id'),
                ],
                'scopes.*.notes' => ['nullable', 'string', 'max:250000'],
                'revisions' => ['array'],
                'revisions.*.id' => [
                    'nullable',
                    'integer',
                    Rule::exists(ProjectRevision::class, 'id')->where(
                        fn ($query) => $project
                            ? $query->where('project_id', $project->id)
                            : $query->whereRaw('0 = 1'),
                    ),
                ],
                'revisions.*.number' => ['required', 'string', 'max:50', 'distinct'],
                'revisions.*.revision_date' => ['nullable', 'date'],
                'revisions.*.notes' => ['nullable', 'string', 'max:2000'],
                'bid_dates' => ['sometimes', 'array'],
                'bid_dates.*.id' => [
                    'nullable',
                    'integer',
                    Rule::exists(ProjectBidDate::class, 'id')->where(
                        fn ($query) => $project
                            ? $query->where('project_id', $project->id)
                            : $query->whereRaw('0 = 1'),
                    ),
                ],
                'bid_dates.*.bid_date' => ['required', 'date', 'distinct'],
                'bid_dates.*.bid_time' => ['nullable', 'date_format:H:i'],
                'bid_dates.*.notes' => ['nullable', 'string', 'max:2000'],
                'addendums' => ['sometimes', 'array'],
                'addendums.*.id' => [
                    'nullable',
                    'integer',
                    Rule::exists(ProjectAddendum::class, 'id')->where(
                        fn ($query) => $project
                            ? $query->where('project_id', $project->id)
                            : $query->whereRaw('0 = 1'),
                    ),
                ],
                'addendums.*.number' => ['required', 'string', 'max:50', 'distinct'],
                'addendums.*.issued_on' => ['nullable', 'date'],
                'addendums.*.notes' => ['nullable', 'string', 'max:60000'],
                'addendums.*.document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,csv,png,jpg,jpeg,webp,txt', 'max:20480'],
                'addendums.*.remove_document' => ['nullable', 'boolean'],
            ];
        }

        if (ProjectAccess::canViewSensitiveFields($user)) {
            $rules = [
                ...$rules,
                'budget_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
                'internal_notes' => ['nullable', 'string', 'max:60000'],
            ];
        }

        if (ProjectAccess::canViewPrices($user)) {
            $rules = [
                ...$rules,
                'prices' => ['sometimes', 'array'],
                'prices.*.id' => [
                    'nullable',
                    'integer',
                    Rule::exists(ProjectPrice::class, 'id')->where(
                        fn ($query) => $project
                            ? $query->where('project_id', $project->id)
                            : $query->whereRaw('0 = 1'),
                    ),
                ],
                'prices.*.label' => ['nullable', 'string', 'max:255'],
                'prices.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            ];
        }

        $rules = [
            ...$rules,
            ...InstallationEstimateSync::rules(),
        ];

        return $request->validate($rules);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function quickContractorId(array $validated): ?int
    {
        $contractorId = isset($validated['contractor_id']) ? (int) $validated['contractor_id'] : 0;

        if ($contractorId > 0) {
            return $contractorId;
        }

        $name = trim((string) ($validated['contractor_name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $role = $validated['contractor_role'] ?? Contractor::ROLE_CONTRACTOR;
        $existing = Contractor::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return $existing->id;
        }

        return Contractor::create([
            'name' => $name,
            'role' => $role,
        ])->id;
    }

    private function uniqueProjectNameRule(?Project $project = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($project): void {
            $name = trim((string) $value);

            if ($name === '') {
                return;
            }

            if ($this->projectNameExists($name, $project?->id)) {
                $fail('A project with this name already exists.');
            }
        };
    }

    private function uniqueProjectNumberRule(?Project $project = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($project): void {
            $number = trim((string) $value);

            if ($number === '') {
                return;
            }

            $taken = Project::query()
                ->where('project_number', $number)
                ->when(
                    $project,
                    fn ($query) => $query->whereKeyNot($project->id),
                )
                ->exists();

            if ($taken) {
                $fail('That project number is already used.');
            }
        };
    }

    private function projectNameExists(string $name, ?int $ignoreProjectId = null): bool
    {
        return Project::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when(
                $ignoreProjectId,
                fn ($query, int $projectId) => $query->whereKeyNot($projectId),
            )
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncNda(Request $request, Project $project, array $validated, bool $inherit = true): void
    {
        if ($inherit && ! $request->exists('is_nda')) {
            NdaAccess::inheritOntoProject($project->fresh() ?? $project);
        }

        if ($request->exists('nda_user_ids')) {
            NdaAccess::sync($project, is_array($validated['nda_user_ids'] ?? null) ? $validated['nda_user_ids'] : []);
        }
    }

    public function projectAttributes(Request $request, array $validated): array
    {
        $user = $request->user();
        $attributes = [
            'project_status_id' => $validated['status_id'],
            'priority' => $validated['priority'],
            'estimated_start_date' => $validated['estimated_start_date'] ?? null,
            'estimated_end_date' => $validated['estimated_end_date'] ?? null,
            'completed_at' => $validated['completed_at'] ?? null,
            'public_notes' => BidApplicationText::sanitize($validated['public_notes'] ?? null),
        ];

        if (array_key_exists('is_nda', $validated)) {
            $attributes = [
                ...$attributes,
                ...NdaAccess::attributes($validated),
            ];
        }

        if (array_key_exists('assigned_to', $validated)) {
            $attributes['assigned_to'] = $validated['assigned_to'];
        }

        if (array_key_exists('project_manager_id', $validated)) {
            $attributes['project_manager_id'] = $validated['project_manager_id'];
        }

        if (! $user->hasUserLevel(UserLevel::PROJECT_MANAGER)) {
            $primaryScope = collect($validated['scopes'] ?? [])
                ->first(fn (array $scope): bool => filled($scope['type'] ?? null));

            $attributes = [
                ...$attributes,
                'name' => $validated['name'],
                'service_type' => $primaryScope['type'] ?? null,
                'site_address_line_1' => $validated['site_address_line_1'] ?? null,
                'site_address_line_2' => $validated['site_address_line_2'] ?? null,
                'site_city' => $validated['site_city'] ?? null,
                'site_state' => $validated['site_state'] ?? null,
                'site_postal_code' => $validated['site_postal_code'] ?? null,
                'site_country' => $validated['site_country'] ?? null,
            ];

            $projectNumber = trim((string) ($validated['project_number'] ?? ''));

            if ($projectNumber !== '') {
                $attributes['project_number'] = $projectNumber;
            }
        }

        if (ProjectAccess::canViewSensitiveFields($user) && array_key_exists('budget_amount', $validated)) {
            $attributes = [
                ...$attributes,
                'budget_amount' => $validated['budget_amount'] ?? null,
                'internal_notes' => BidApplicationText::sanitize($validated['internal_notes'] ?? null),
            ];
        } elseif (ProjectAccess::canViewSensitiveFields($user)) {
            $attributes['internal_notes'] = BidApplicationText::sanitize($validated['internal_notes'] ?? null);
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function syncProjectRelations(Request $request, Project $project, array $validated): void
    {
        $this->syncAccessUsers($project, $validated);

        if ($request->user()->hasUserLevel(UserLevel::PROJECT_MANAGER)) {
            return;
        }

        $this->syncContractors($project, $validated['contractors'] ?? []);
        if (array_key_exists('company_uuids', $validated) && ProjectAccess::canViewCompanies($request->user())) {
            $project->contactCompanies()->sync(
                ContactCompany::query()->whereIn('uuid', $validated['company_uuids'] ?? [])->pluck('id')->all(),
            );
        }
        $this->syncScopes($project, $validated['scopes'] ?? []);

        if (array_key_exists('revisions', $validated) && ProjectAccess::canViewRevisions($request->user())) {
            $this->syncRevisions($project, $validated['revisions'], $request->user());
        }

        if (array_key_exists('bid_dates', $validated)) {
            $this->syncBidDates($project, $validated['bid_dates'], $request->user());
        }

        if (array_key_exists('addendums', $validated) && ProjectAccess::canViewAddendums($request->user())) {
            $this->syncAddendums($project, $validated['addendums'], $request->user(), $request);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncInstallationEstimates(Request $request, Project $project, array $validated): void
    {
        if (! array_key_exists('installation_estimate_packages', $validated)) {
            return;
        }

        InstallationEstimateSync::sync(
            $project,
            $validated['installation_estimate_packages'],
            $request->user(),
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncAccessUsers(Project $project, array $validated): void
    {
        if (! array_key_exists('access_user_ids', $validated)) {
            return;
        }

        $project->accessUsers()->sync(
            collect($validated['access_user_ids'])
                ->map(fn (mixed $id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all(),
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncPrices(Project $project, array $validated): void
    {
        if (! array_key_exists('prices', $validated) || ! ProjectAccess::canViewPrices(request()->user())) {
            return;
        }

        $kept = [];

        foreach (array_values($validated['prices']) as $index => $price) {
            $label = trim((string) ($price['label'] ?? ''));
            $amount = $price['amount'] ?? null;
            $blank = $label === '' && ($amount === null || $amount === '');

            if ($blank) {
                continue;
            }

            if ($label === '' || $amount === null || $amount === '') {
                throw ValidationException::withMessages([
                    "prices.$index.label" => 'Enter what this price covers and the amount.',
                ]);
            }

            $attributes = [
                'label' => $label,
                'amount' => $amount,
                'sort_order' => count($kept),
            ];
            $id = $price['id'] ?? null;

            if ($id) {
                $project->prices()->whereKey($id)->update($attributes);
                $kept[] = (int) $id;
            } else {
                $kept[] = $project->prices()->create($attributes)->id;
            }
        }

        $project->prices()->when(
            $kept !== [],
            fn ($query) => $query->whereNotIn('id', $kept),
        )->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $contractors
     */
    private function syncContractors(Project $project, array $contractors): void
    {
        $contractorIds = collect($contractors)
            ->map(fn (array $contractor): ?int => $this->resolveContractor($contractor))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $project->contractors()->sync($contractorIds);
    }

    /**
     * @param  array<string, mixed>  $contractor
     */
    private function resolveContractor(array $contractor): ?int
    {
        $contractorId = $contractor['contractor_id'] ?? null;
        $companyName = trim((string) ($contractor['company_name'] ?? ''));
        $contactName = trim((string) ($contractor['contact_name'] ?? ''));
        $email = trim((string) ($contractor['email'] ?? ''));
        $phoneNumber = trim((string) ($contractor['phone_number'] ?? ''));
        $hasContactFields = array_key_exists('contact_name', $contractor)
            || array_key_exists('email', $contractor)
            || array_key_exists('phone_number', $contractor);

        if (! $contractorId && $companyName === '') {
            return null;
        }

        $record = $contractorId
            ? Contractor::query()->with('contacts')->find($contractorId)
            : null;

        if (! $record && $companyName !== '') {
            $record = Contractor::query()
                ->with('contacts')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($companyName)])
                ->first();
        }

        if (! $record && $companyName !== '') {
            $record = Contractor::create([
                'name' => $companyName,
            ]);
            $record->setRelation('contacts', collect());
        }

        if (! $record) {
            return null;
        }

        if ($companyName !== '' && strcasecmp($record->name, $companyName) !== 0) {
            $nameTaken = Contractor::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($companyName)])
                ->whereKeyNot($record->id)
                ->exists();

            if (! $nameTaken) {
                $record->update(['name' => $companyName]);
            }
        }

        if ($hasContactFields) {
            $this->syncContractorPrimaryContact(
                $record,
                $contactName,
                $email,
                $phoneNumber,
                $companyName,
            );
        }

        return $record->id;
    }

    private function syncContractorPrimaryContact(
        Contractor $contractor,
        string $contactName,
        string $email,
        string $phoneNumber,
        string $companyName,
    ): void {
        $contractor->loadMissing('contacts');

        $contact = $contractor->contacts->firstWhere('is_primary', true)
            ?? $contractor->contacts->first();

        if ($contactName === '' && $email === '' && $phoneNumber === '' && ! $contact) {
            return;
        }

        $attributes = [
            'name' => $contactName !== ''
                ? $contactName
                : ($contact?->name ?: ($companyName !== '' ? $companyName : $contractor->name)),
            'email' => $email !== '' ? $email : null,
            'phone_number' => $phoneNumber !== '' ? $phoneNumber : null,
        ];

        if ($contact) {
            $contact->update($attributes);

            return;
        }

        $contractor->contacts()->create([
            ...$attributes,
            'is_primary' => true,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $scopes
     */
    private function syncScopes(Project $project, array $scopes): void
    {
        $scopes = collect($scopes)
            ->filter(fn (array $scope): bool => filled($scope['type'] ?? null))
            ->unique(fn (array $scope): string => (string) $scope['type'])
            ->values()
            ->map(fn (array $scope): array => [
                'scope_type' => $scope['type'],
                'product_id' => $scope['product_id'] ?? null,
                'service_id' => $scope['service_id'] ?? null,
                'notes' => BidApplicationText::sanitize($scope['notes'] ?? null),
            ]);

        $project->scopes()->delete();
        $project->scopes()->createMany($scopes->all());
    }

    /**
     * @param  array<int, array<string, mixed>>  $revisions
     */
    private function syncRevisions(Project $project, array $revisions, User $user): void
    {
        $revisions = collect($revisions)
            ->filter(fn (array $revision): bool => filled($revision['number'] ?? null))
            ->unique(fn (array $revision): string => strtolower(trim((string) $revision['number'])))
            ->values();

        $keptIds = [];

        foreach ($revisions as $revision) {
            $revisionId = (int) ($revision['id'] ?? 0);
            $existing = $revisionId > 0
                ? $project->revisions()->whereKey($revisionId)->first()
                : null;

            $attributes = [
                'number' => trim((string) $revision['number']),
                'revision_date' => $revision['revision_date'] ?: null,
                'notes' => $revision['notes'] ?? null,
            ];

            if ($existing) {
                $existingDate = $existing->revision_date?->toDateString();
                $changed = $existing->number !== $attributes['number']
                    || $existingDate !== $attributes['revision_date']
                    || trim((string) ($existing->notes ?? '')) !== trim((string) ($attributes['notes'] ?? ''));

                if ($changed) {
                    $attributes['user_id'] = $user->id;
                }

                $existing->update($attributes);
                $keptIds[] = $existing->id;

                continue;
            }

            $created = $project->revisions()->create([
                ...$attributes,
                'user_id' => $user->id,
            ]);
            $keptIds[] = $created->id;
        }

        $project->revisions()
            ->when(
                $keptIds !== [],
                fn ($query) => $query->whereKeyNot($keptIds),
                fn ($query) => $query,
            )
            ->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $bidDates
     */
    private function syncBidDates(Project $project, array $bidDates, User $user): void
    {
        $bidDates = collect($bidDates)
            ->filter(fn (array $bidDate): bool => filled($bidDate['bid_date'] ?? null))
            ->unique(fn (array $bidDate): string => (string) $bidDate['bid_date'])
            ->values();

        $keptIds = [];

        foreach ($bidDates as $bidDate) {
            $bidDateId = (int) ($bidDate['id'] ?? 0);
            $existing = $bidDateId > 0
                ? $project->bidDates()->whereKey($bidDateId)->first()
                : null;
            $attributes = [
                'bid_date' => $bidDate['bid_date'],
                'bid_time' => $this->bidTimeValue($bidDate['bid_time'] ?? null),
                'notes' => filled($bidDate['notes'] ?? null) ? trim((string) $bidDate['notes']) : null,
            ];

            if ($existing) {
                $changed = $existing->bid_date?->toDateString() !== $attributes['bid_date']
                    || $this->bidTimeValue($existing->bid_time) !== $attributes['bid_time']
                    || trim((string) ($existing->notes ?? '')) !== trim((string) ($attributes['notes'] ?? ''));

                if ($changed) {
                    $attributes['user_id'] = $user->id;
                }

                $existing->update($attributes);
                $keptIds[] = $existing->id;

                continue;
            }

            $keptIds[] = $project->bidDates()->create([
                ...$attributes,
                'user_id' => $user->id,
            ])->id;
        }

        $project->bidDates()
            ->when($keptIds !== [], fn ($query) => $query->whereKeyNot($keptIds))
            ->delete();
    }

    private function bidTimeValue(mixed $value): ?string
    {
        $time = trim((string) $value);

        if ($time === '') {
            return null;
        }

        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)/', $time, $match)) {
            return null;
        }

        return $match[1].':'.$match[2];
    }

    /**
     * @param  array<int, array<string, mixed>>  $addendums
     */
    private function syncAddendums(Project $project, array $addendums, User $user, Request $request): void
    {
        $addendums = collect($addendums)
            ->map(function (array $addendum, int|string $index) use ($request): array {
                $uploaded = $request->file("addendums.$index.document");
                $addendum['_document'] = $uploaded instanceof UploadedFile ? $uploaded : null;

                return $addendum;
            })
            ->filter(fn (array $addendum): bool => filled($addendum['number'] ?? null))
            ->unique(fn (array $addendum): string => strtolower(trim((string) $addendum['number'])))
            ->values();

        $keptIds = [];

        foreach ($addendums as $addendum) {
            $addendumId = (int) ($addendum['id'] ?? 0);
            $existing = $addendumId > 0
                ? $project->addendums()->whereKey($addendumId)->first()
                : null;
            $attributes = [
                'number' => trim((string) $addendum['number']),
                'issued_on' => $addendum['issued_on'] ?: null,
                'notes' => $this->addendumNotes($addendum['notes'] ?? null),
            ];

            if ($existing) {
                $changed = $existing->number !== $attributes['number']
                    || $existing->issued_on?->toDateString() !== $attributes['issued_on']
                    || trim((string) ($existing->notes ?? '')) !== trim((string) ($attributes['notes'] ?? ''));

                if ($changed) {
                    $attributes['user_id'] = $user->id;
                }

                $existing->update($attributes);
                $this->syncAddendumDocument($existing, $addendum);
                $keptIds[] = $existing->id;

                continue;
            }

            $created = $project->addendums()->create([
                ...$attributes,
                'user_id' => $user->id,
            ]);
            $this->syncAddendumDocument($created, $addendum);
            $keptIds[] = $created->id;
        }

        $project->addendums()
            ->when($keptIds !== [], fn ($query) => $query->whereKeyNot($keptIds))
            ->get()
            ->each(function (ProjectAddendum $addendum): void {
                $addendum->deleteStoredDocument();
                $addendum->delete();
            });
    }

    private function addendumNotes(mixed $notes): ?string
    {
        $notes = is_string($notes) ? trim($notes) : '';

        if ($notes === '' || BidApplicationText::isEmpty($notes)) {
            return null;
        }

        if (strip_tags($notes) === $notes) {
            return $notes;
        }

        return BidApplicationText::sanitize($notes);
    }

    /**
     * @param  array<string, mixed>  $addendum
     */
    private function syncAddendumDocument(ProjectAddendum $addendum, array $input): void
    {
        $uploaded = $input['_document'] ?? null;
        $remove = filter_var($input['remove_document'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($uploaded instanceof UploadedFile) {
            $addendum->storeDocument($uploaded);
            $addendum->save();

            return;
        }

        if ($remove && filled($addendum->document_path)) {
            $addendum->deleteStoredDocument();
            $addendum->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function projectPayload(Project $project, User $user, bool $summary = false): array
    {
        $project->loadMissing('projectManager:id,name');

        $payload = [
            'id' => $project->id,
            'uuid' => $project->uuid,
            'project_number' => $project->project_number,
            'name' => $project->name,
            'service_type' => $project->service_type,
            'status_id' => $project->project_status_id,
            'status' => $project->status?->name,
            'status_slug' => $project->status?->slug,
            'priority' => $project->priority,
            'estimated_start_date' => $project->estimated_start_date?->toDateString(),
            'estimated_end_date' => $project->estimated_end_date?->toDateString(),
            'completed_at' => $project->completed_at?->toDateString(),
            'public_notes' => $summary ? null : $project->public_notes,
            'nda' => NdaAccess::covered($project),
            'is_nda' => (bool) $project->is_nda,
            'nda_signed_at' => $summary ? null : $project->nda_signed_at?->toDateString(),
            'nda_expires_at' => $summary ? null : $project->nda_expires_at?->toDateString(),
            'nda_notes' => $summary ? null : $project->nda_notes,
            'nda_user_ids' => $summary ? [] : $project->ndaUsers()->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all(),
            'site_address_line_1' => $project->site_address_line_1,
            'site_address_line_2' => $project->site_address_line_2,
            'site_city' => $project->site_city,
            'site_state' => $project->site_state,
            'site_postal_code' => $project->site_postal_code,
            'site_country' => $project->site_country,
            'companies' => ProjectAccess::canViewCompanies($user)
                ? $project->contactCompanies
                    ->map(fn (ContactCompany $company): array => [
                        'uuid' => $company->uuid,
                        'name' => $company->name,
                        'main_office' => $company->headquarters
                            ? collect([$company->headquarters->city, $company->headquarters->state])->filter()->implode(', ')
                            : null,
                    ])
                    ->values()
                    ->all()
                : [],
            'contractors' => $project->contractors
                ->map(fn (Contractor $contractor): array => [
                    'id' => $contractor->id,
                    'name' => $contractor->name,
                    'role' => $contractor->role ?: Contractor::ROLE_CONTRACTOR,
                    'contact_name' => $contractor->contact_name,
                    'email' => $contractor->email,
                    'phone_number' => $contractor->phone_number,
                    'contacts' => $summary
                        ? []
                        : $contractor->contacts
                            ->map(fn ($contact): array => [
                                'id' => $contact->id,
                                'name' => $contact->name,
                                'title' => $contact->title,
                                'email' => $contact->email,
                                'phone_number' => $contact->phone_number,
                                'phone_type' => $contact->phone_type,
                                'is_primary' => $contact->is_primary,
                            ])
                            ->values()
                            ->all(),
                ])
                ->values()
                ->all(),
            'scopes' => $project->scopes
                ->map(fn (ProjectScope $scope): array => [
                    'id' => $scope->id,
                    'type' => $scope->scope_type,
                    'product_id' => $scope->product_id,
                    'product_name' => $scope->product?->name,
                    'product_abbreviation' => $scope->product?->abbreviation,
                    'service_id' => $scope->service_id,
                    'service_name' => $scope->service?->name,
                    'notes' => $summary ? null : $scope->notes,
                ])
                ->values()
                ->all(),
            'revisions' => $summary || ! ProjectAccess::canViewRevisions($user)
                ? []
                : $project->revisions
                    ->map(fn (ProjectRevision $revision): array => [
                        'id' => $revision->id,
                        'number' => $revision->number,
                        'revision_date' => $revision->revision_date?->toDateString(),
                        'notes' => $revision->notes,
                        'user_id' => $revision->user_id,
                        'user' => $revision->user
                            ? [
                                'id' => $revision->user->id,
                                'name' => $revision->user->name,
                            ]
                            : null,
                    ])
                    ->values()
                    ->all(),
            'bid_date' => $project->bidDates->first()?->bid_date?->toDateString(),
            'addendums_count' => ProjectAccess::canViewAddendums($user) ? $project->addendums->count() : 0,
            'bid_dates' => $project->bidDates
                ->map(fn (ProjectBidDate $bidDate): array => [
                    'id' => $bidDate->id,
                    'bid_date' => $bidDate->bid_date?->toDateString(),
                    'bid_time' => $this->bidTimeValue($bidDate->bid_time),
                    'notes' => $bidDate->notes,
                    'user_id' => $summary ? null : $bidDate->user_id,
                    'user' => ! $summary && $bidDate->user
                        ? [
                            'id' => $bidDate->user->id,
                            'name' => $bidDate->user->name,
                        ]
                        : null,
                ])
                ->values()
                ->all(),
            'addendums' => ProjectAccess::canViewAddendums($user)
                ? $project->addendums
                    ->map(fn (ProjectAddendum $addendum): array => $summary
                        ? [
                            'id' => $addendum->id,
                            'number' => $addendum->number,
                            'issued_on' => $addendum->issued_on?->toDateString(),
                            'notes' => null,
                        ]
                        : [
                            'id' => $addendum->id,
                            'number' => $addendum->number,
                            'issued_on' => $addendum->issued_on?->toDateString(),
                            'notes' => $addendum->notes,
                            'document' => filled($addendum->document_path)
                                ? [
                                    'name' => $addendum->document_name,
                                    'url' => route('admin.projects.addendums.document', [$project, $addendum->uuid]),
                                ]
                                : null,
                            'user_id' => $addendum->user_id,
                            'user' => $addendum->user
                                ? [
                                    'id' => $addendum->user->id,
                                    'name' => $addendum->user->name,
                                ]
                                : null,
                        ])
                    ->values()
                    ->all()
                : [],
            'assigned_to' => $project->assigned_to,
            'assignee' => $project->assignee
                ? [
                    'id' => $project->assignee->id,
                    'name' => $project->assignee->name,
                ]
                : null,
            'project_manager' => $project->projectManager
                ? [
                    'id' => $project->projectManager->id,
                    'name' => $project->projectManager->name,
                ]
                : null,
            'created_at' => $project->created_at?->toFormattedDateString(),
            'updated_at' => $project->updated_at?->toFormattedDateString(),
            'quotation' => $this->linkedQuotation($project),
            'bid' => $this->linkedBid($project),
            'takeoff' => $this->linkedTakeoff($project),
            'takeoff_openings' => $summary ? [] : $this->linkedTakeoffOpenings($project),
            'installation_estimates' => $this->linkedInstallationEstimates($project),
            'installation_estimate_packages' => $summary
                ? []
                : $project->installationEstimatePackages()->with('lines')->get()
                    ->map(fn ($package): array => $package->toEditorArray())
                    ->values()
                    ->all(),
            'work_schedule' => $this->linkedWorkSchedule($project),
            'bids_count' => (int) ($project->bids_count ?? $project->bids()->count()),
            'latest_bid_id' => $project->latest_bid_id
                ? (int) $project->latest_bid_id
                : ($project->relationLoaded('bids')
                    ? $project->bids->sortByDesc('id')->first()?->id
                    : null),
            'latest_bid_uuid' => $project->latest_bid_uuid
                ?? ($project->relationLoaded('bids')
                    ? $project->bids->sortByDesc('id')->first()?->uuid
                    : null),
            'bid_scopes' => $this->bidScopePayload($project),
        ];

        if (! $summary) {
            $tracker = ProjectTracker::payload($project);

            if (! ProjectAccess::canViewPrices($user)) {
                unset(
                    $tracker['cost_items'],
                    $tracker['payment_milestones'],
                    $tracker['customer_deposit_pct'],
                    $tracker['est_total_direct_cost'],
                    $tracker['est_gross_profit'],
                    $tracker['est_gross_margin_pct'],
                    $tracker['deposit_required_amount'],
                    $tracker['flags'],
                    $tracker['pricing_class_id'],
                    $tracker['payment_billing_plan'],
                );
            }

            $payload = [
                ...$payload,
                ...$tracker,
            ];
        }

        if (! $summary) {
            $payload = [
                ...$payload,
                'creator' => $project->creator
                    ? [
                        'id' => $project->creator->id,
                        'name' => $project->creator->name,
                    ]
                    : null,
                'access_users' => $project->loadMissing('accessUsers.level:id,name')->accessUsers
                    ->map(fn (User $accessUser): array => [
                        'id' => $accessUser->id,
                        'name' => $accessUser->name,
                        'email' => $accessUser->email,
                        'level' => $accessUser->level?->name,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        if (ProjectAccess::canViewSensitiveFields($user)) {
            $payload = [
                ...$payload,
                'budget_amount' => $project->budget_amount,
                'internal_notes' => $summary ? null : $project->internal_notes,
            ];
        }

        if (ProjectAccess::canViewPrices($user)) {
            $payload['prices'] = $summary
                ? []
                : $project->prices
                    ->map(fn (ProjectPrice $price): array => [
                        'id' => $price->id,
                        'label' => $price->label,
                        'amount' => $price->amount,
                    ])
                    ->values()
                    ->all();
        }

        return $payload;
    }

    /**
     * @return array{uuid: string, number: string|null, title: string|null, status: string, status_label: string}|null
     */
    private function linkedQuotation(Project $project): ?array
    {
        $quotation = $project->relationLoaded('quotations')
            ? $project->quotations->sortByDesc('id')->first()
            : $project->quotations()->latest('id')->first();

        if (! $quotation) {
            return null;
        }

        return [
            'uuid' => $quotation->uuid,
            'number' => $quotation->quotation_number,
            'title' => $quotation->title,
            'status' => (string) $quotation->status,
            'status_label' => Quotation::statusLabel((string) $quotation->status),
        ];
    }

    /**
     * @return array{uuid: string, status: string}|null
     */
    private function linkedBid(Project $project): ?array
    {
        $bid = $project->relationLoaded('bids')
            ? $project->bids->sortByDesc('id')->first()
            : $project->bids()->latest('id')->first();

        if (! $bid) {
            return null;
        }

        $bid->loadMissing('stages.type');
        $stage = $bid->stages->last()?->type?->name;

        return [
            'uuid' => $bid->uuid,
            'status' => $stage ?: 'No stage',
        ];
    }

    /**
     * @return array{uuid: string, title: string, status: string, status_label: string}|null
     */
    private function linkedWorkSchedule(Project $project): ?array
    {
        $schedule = $project->relationLoaded('workSchedules')
            ? $project->workSchedules->sortByDesc('id')->first()
            : $project->workSchedules()->withCount('employees')->first();

        if (! $schedule) {
            return null;
        }

        return [
            'uuid' => $schedule->uuid,
            'starts_on' => $schedule->starts_on?->toDateString(),
            'ends_on' => $schedule->ends_on?->toDateString(),
            'status' => (string) $schedule->status,
            'status_label' => Str::headline((string) $schedule->status),
            'employees_count' => (int) ($schedule->employees_count ?? $schedule->employees()->count()),
            'schedules_count' => $project->workSchedules->count(),
        ];
    }

    /**
     * @return array{count: int, total: float}|null
     */
    private function linkedInstallationEstimates(Project $project): ?array
    {
        $packages = $project->installationEstimatePackages()->with('lines')->get();

        if ($packages->isEmpty()) {
            return null;
        }

        return [
            'count' => $packages->count(),
            'total' => round($packages->sum(fn ($package): float => InstallationEstimateCalculator::packageTotals($package)['grand']), 2),
        ];
    }

    private function linkedTakeoff(Project $project): ?array
    {
        $takeoff = $project->relationLoaded('takeoffs')
            ? $project->takeoffs->sortByDesc('id')->first()
            : $project->takeoffs()->latest('id')->first();

        if (! $takeoff) {
            return null;
        }

        $status = (string) $takeoff->status;

        return [
            'uuid' => $takeoff->uuid,
            'title' => $takeoff->title,
            'status' => $status,
            'status_label' => match ($status) {
                'draft' => 'Draft',
                'in_review' => 'In review',
                'approved' => 'Approved',
                'archived' => 'Archived',
                default => Str::headline($status),
            },
        ];
    }

    /**
     * @return list<array{uuid: string, tag: string, label: string, quantity: string, opening_type: string, hardware_set: string|null, location: string|null}>
     */
    private function linkedTakeoffOpenings(Project $project): array
    {
        $takeoff = $project->relationLoaded('takeoffs')
            ? $project->takeoffs->sortByDesc('id')->first()
            : $project->takeoffs()->latest('id')->first();

        if (! $takeoff) {
            return [];
        }

        return $takeoff->openings()
            ->where(function ($query): void {
                $query->whereNull('disposition')
                    ->orWhereNotIn('disposition', ['excluded', 'not_applicable']);
            })
            ->get()
            ->map(fn (TakeoffOpening $opening): array => [
                'uuid' => $opening->uuid,
                'tag' => (string) ($opening->tag ?: $opening->label()),
                'label' => $opening->label(),
                'quantity' => (string) ($opening->quantity ?: 1),
                'opening_type' => (string) $opening->opening_type,
                'hardware_set' => $opening->hardware_set,
                'location' => $opening->location,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function bidScopePayload(Project $project): array
    {
        $latestBid = $project->relationLoaded('bids')
            ? $project->bids->sortByDesc('id')->first()
            : $project->bids()->with('scopes.title')->latest('id')->first();

        if (! $latestBid) {
            return [];
        }

        $latestBid->loadMissing('scopes.title');

        return $latestBid->scopes
            ->map(fn ($scope): ?array => filled($scope->title?->name)
                ? [
                    'id' => $scope->id,
                    'name' => (string) $scope->title->name,
                ]
                : null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return list<array{uuid: string, name: string, users: list<array{uuid: string, name: string, email: string, level: ?string}>}>
     */
    private function projectCompanyOptions(): array
    {
        $companies = ContactCompany::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'uuid', 'name', 'is_nda']);
        $clients = ClientCompany::query()
            ->whereIn('contact_company_id', $companies->pluck('id'))
            ->with(['users.level:id,name'])
            ->get()
            ->keyBy('contact_company_id');

        return $companies
            ->map(function (ContactCompany $company) use ($clients): array {
                $client = $clients->get($company->id);

                return [
                    'uuid' => $company->uuid,
                    'name' => $company->name,
                    'is_nda' => (bool) $company->is_nda,
                    'users' => $client
                        ? $client->users
                            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                            ->map(fn (User $member): array => [
                                'uuid' => $member->uuid,
                                'name' => $member->name,
                                'email' => $member->email,
                                'level' => $member->level?->name,
                            ])
                            ->values()
                            ->all()
                        : [],
                ];
            })
            ->all();
    }

    public function options(User $user, ?Project $project = null, bool $withAccessUsers = false): array
    {
        return [
            'statuses' => ProjectStatus::query()
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (ProjectStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                    'slug' => $status->slug,
                ])
                ->all(),
            'priorities' => Project::PRIORITIES,
            'priorityOptions' => ProjectPriority::query()
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (ProjectPriority $priority): array => [
                    'id' => $priority->id,
                    'name' => $priority->name,
                    'slug' => $priority->slug,
                ])
                ->all(),
            'serviceTypes' => Project::SERVICE_TYPES,
            'scopeTypes' => ProjectScopeType::query()
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (ProjectScopeType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'slug' => $type->slug,
                ])
                ->all(),
            'products' => Product::query()
                ->whereKindIn(Product::KINDS)
                ->with('productKind:id,name')
                ->orderByKindName()
                ->orderBy('name')
                ->get(['id', 'name', 'abbreviation', 'kind_id'])
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'abbreviation' => $product->abbreviation,
                    'kind' => $product->kind,
                ])
                ->all(),
            'services' => Service::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                ])
                ->all(),
            'companies' => ProjectAccess::canViewCompanies($user)
                ? $this->projectCompanyOptions()
                : [],
            'pricingClasses' => PricingClass::query()
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (PricingClass $class): array => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'slug' => $class->slug,
                ])
                ->all(),
            'vendorCompanies' => Company::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Company $company): array => [
                    'id' => $company->id,
                    'name' => $company->name,
                ])
                ->all(),
            'laborSkills' => $this->laborSkillOptions(),
            'contractors' => Contractor::query()
                ->with([
                    'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('name'),
                ])
                ->orderBy('name')
                ->get()
                ->map(fn (Contractor $contractor): array => [
                    'id' => $contractor->id,
                    'name' => $contractor->name,
                    'role' => $contractor->role ?: Contractor::ROLE_CONTRACTOR,
                    'contact_name' => $contractor->contact_name,
                    'email' => $contractor->email,
                    'phone_number' => $contractor->phone_number,
                ])
                ->all(),
            'accessUsers' => $withAccessUsers ? $this->accessUserOptions($user, $project) : [],
            'assignees' => User::superAdministratorOptions(),
            'projectManagers' => User::projectManagerOptions(),
            'can' => $this->capabilities($user),
            'nextProjectNumber' => Project::nextNumber(),
        ];
    }

    /**
     * @return list<array{id: int, name: string, email: string|null, level: string|null}>
     */
    private function accessUserOptions(User $viewer, ?Project $project = null): array
    {
        $selectedIds = $project
            ? $project->accessUsers()->pluck('users.id')
            : collect();

        return User::query()
            ->with('level:id,name')
            ->visibleTo($viewer)
            ->where(function (Builder $query) use ($selectedIds): void {
                $query->where(function (Builder $query): void {
                    $query->whereDoesntHave('level', function (Builder $query): void {
                        $query->whereIn('name', UserLevel::clientNames());
                    });
                });

                if ($selectedIds->isNotEmpty()) {
                    $query->orWhereIn('users.id', $selectedIds);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'level_id'])
            ->map(fn (User $accessUser): array => [
                'id' => $accessUser->id,
                'name' => $accessUser->name,
                'email' => $accessUser->email,
                'level' => $accessUser->level?->name,
            ])
            ->all();
    }

    /**
     * @return array<string, bool>
     */
    private function capabilities(User $user): array
    {
        return [
            'create' => ProjectAccess::canCreate($user),
            'update' => ProjectAccess::canUpdate($user),
            'delete' => ProjectAccess::canDelete($user),
            'viewSensitiveFields' => ProjectAccess::canViewSensitiveFields($user),
            'viewCompanies' => ProjectAccess::canViewCompanies($user),
            'viewAddendums' => ProjectAccess::canViewAddendums($user),
            'viewPrices' => ProjectAccess::canViewPrices($user),
            'viewRevisions' => ProjectAccess::canViewRevisions($user),
        ];
    }

    /**
     * @return list<array{id: int, name: string, rates: list<array{id: string, rate_type: string, custom_rate_type: string|null, amount: string}>}>
     */
    private function laborSkillOptions(): array
    {
        $ratesBySkill = EmployeePayRate::query()
            ->whereNotNull('skill_id')
            ->orderBy('rate_type')
            ->orderBy('amount')
            ->get(['id', 'skill_id', 'rate_type', 'custom_rate_type', 'amount'])
            ->groupBy('skill_id');

        return Skill::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Skill $skill) use ($ratesBySkill): array {
                $rates = collect($ratesBySkill->get($skill->id, []))
                    ->unique(fn (EmployeePayRate $rate): string => implode('|', [
                        $rate->rate_type,
                        strtolower(trim((string) $rate->custom_rate_type)),
                        (string) $rate->amount,
                    ]))
                    ->values()
                    ->map(fn (EmployeePayRate $rate): array => [
                        'id' => implode(':', [
                            $rate->rate_type,
                            strtolower(trim((string) $rate->custom_rate_type)),
                            (string) $rate->amount,
                        ]),
                        'rate_type' => $rate->rate_type,
                        'custom_rate_type' => $rate->custom_rate_type,
                        'amount' => (string) $rate->amount,
                    ])
                    ->all();

                return [
                    'id' => $skill->id,
                    'name' => $skill->name,
                    'rates' => $rates,
                ];
            })
            ->all();
    }

    private function dropHiddenProjectSections(Request $request, User $user): void
    {
        if (! ProjectAccess::canViewCompanies($user)) {
            $request->request->remove('company_uuids');
        }

        if (! ProjectAccess::canViewRevisions($user)) {
            $request->request->remove('revisions');
        }

        if (! ProjectAccess::canViewAddendums($user)) {
            $request->request->remove('addendums');
            $request->files->remove('addendums');
        }

        if (! ProjectAccess::canViewPrices($user)) {
            $request->request->remove('prices');
            $request->request->remove('price_label');
            $request->request->remove('price_amount');
            $request->request->remove('cost_items');
            $request->request->remove('payment_milestones');
            $request->request->remove('customer_deposit_pct');
        }
    }
}
