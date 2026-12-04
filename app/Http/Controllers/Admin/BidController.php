<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bid;
use App\Models\BidPricing;
use App\Models\BidPricingItem;
use App\Models\BidPricingStatus;
use App\Models\BidRevision;
use App\Models\BidScope;
use App\Models\BidScopeProduct;
use App\Models\BidScopeTitle;
use App\Models\BidStage;
use App\Models\BidStageType;
use App\Models\BidTextField;
use App\Models\BidTextTemplate;
use App\Models\Company;
use App\Models\PreBid;
use App\Models\PrintLayout;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectPrice;
use App\Models\ProjectScopeType;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\BidAccess;
use App\Support\BidApplicationText;
use App\Support\BidDocument;
use App\Support\BidListDocument;
use App\Support\BidListVersion;
use App\Support\DocumentAppearance;
use App\Support\DocumentLayoutElements;
use App\Support\DocumentLogo;
use App\Support\DocumentTextCase;
use App\Support\PrintLayoutCatalog;
use App\Support\QuotationAccess;
use App\Support\QuotationToBid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BidController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        $search = (string) $request->query('search', '');
        $highlight = (string) $request->query('highlight', '');
        $listingQuery = $this->bidListingQuery($request);

        return Inertia::render('Admin/Bids/Index', [
            'filters' => [
                'search' => $search,
                'highlight' => $highlight !== '' ? $highlight : null,
            ],
            'options' => $this->options($request->user()),
            'summary' => $this->bidStageSummary($listingQuery, $request->user()),
            'bids' => (clone $listingQuery)
                ->when($highlight !== '', function ($query) use ($highlight): void {
                    $query->orderByRaw('CASE WHEN uuid = ? THEN 0 ELSE 1 END', [$highlight]);
                })
                ->latest()
                ->paginate(10)
                ->withQueryString()
                ->through(fn (Bid $bid): array => $this->bidPayload($bid, summary: true)),
            'listVersion' => BidListVersion::current(),
        ]);
    }

    public function version(Request $request): JsonResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return response()->json([
            'version' => BidListVersion::current(),
        ]);
    }

    public function printList(Request $request): HttpResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return $this->listDocument($request)->printResponse('admin.bids.list');
    }

    public function exportListPdf(Request $request): HttpResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return $this->listDocument($request)->pdfResponse();
    }

    public function exportListWord(Request $request): BinaryFileResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return $this->listDocument($request)->wordResponse();
    }

    public function create(Request $request): Response
    {
        abort_unless(BidAccess::canCreate($request->user()), 403);

        $quotation = $request->query('quotation');
        $importQuotationUuid = is_string($quotation) && ctype_digit($quotation)
            ? Quotation::query()->whereKey($quotation)->value('uuid')
            : (is_string($quotation) ? $quotation : null);

        return Inertia::render('Admin/Bids/Create', [
            'options' => $this->options($request->user()),
            'importQuotationUuid' => $importQuotationUuid ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(BidAccess::canCreate($request->user()), 403);

        $validated = $this->validatedBid($request);

        $bid = DB::transaction(function () use ($request, $validated): Bid {
            $bid = Bid::create([
                'project_id' => $validated['project_id'],
                'quotation_id' => $validated['quotation_id'] ?? null,
                'assigned_to' => $validated['assigned_to'] ?? null,
                'bid_scope_text_template_id' => $validated['bid_scope_text_template_id'] ?? null,
                'include_signature' => $validated['include_signature'] ?? true,
                'scope_of_work_text' => $this->scopeOfWorkText($validated),
                'created_by' => $request->user()->id,
                ...$this->bidPageAttributes($request->user(), $validated),
            ]);

            $this->syncBidRelations($bid, $validated, $request->user());

            return $bid;
        });

        if ($request->expectsJson()) {
            return response()->json(['document' => $this->bidPayload($bid)], 201);
        }

        return redirect()
            ->route('admin.bids.index', ['highlight' => $bid->uuid])
            ->with('success', 'Bid created successfully.');
    }

    public function show(Request $request, Bid $bid): Response
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        $bid->load([
            'project:id,name,project_number,site_address_line_1,site_address_line_2,site_city,site_state,site_postal_code,site_country',
            'project.contractors.contacts',
            'quotation:id,quotation_number,title',
            'creator:id,name',
            'assignee:id,name',
            'stages.type',
            'scopes.title',
            'scopes.products.product.productKind',
            'scopes.products.service',
            'pricings.items.status',
            'revisions.user:id,name',
        ]);

        return Inertia::render('Admin/Bids/Show', [
            'bid' => $this->bidPayload($bid),
            'options' => $this->options($request->user()),
        ]);
    }

    public function print(Request $request, Bid $bid): HttpResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return BidDocument::for($bid, $request->user())->printResponse('admin.bids.document');
    }

    public function exportPdf(Request $request, Bid $bid): HttpResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return BidDocument::for($bid, $request->user())->pdfResponse();
    }

    public function exportWord(Request $request, Bid $bid): BinaryFileResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return BidDocument::for($bid, $request->user())->wordResponse();
    }

    public function edit(Request $request, Bid $bid): Response
    {
        abort_unless(BidAccess::canUpdate($request->user()), 403);

        $bid->load([
            'project:id,name,project_number,site_address_line_1,site_address_line_2,site_city,site_state,site_postal_code,site_country',
            'project.contractors.contacts',
            'quotation:id,quotation_number,title',
            'assignee:id,name',
            'stages.type',
            'scopes.title',
            'scopes.products.product.productKind',
            'scopes.products.service',
            'pricings.items.status',
            'revisions.user:id,name',
        ]);

        return Inertia::render('Admin/Bids/Edit', [
            'bid' => $this->bidPayload($bid),
            'options' => $this->options($request->user()),
        ]);
    }

    public function update(Request $request, Bid $bid): RedirectResponse|JsonResponse
    {
        abort_unless(BidAccess::canUpdate($request->user()), 403);

        $validated = $this->validatedBid($request, $bid);

        DB::transaction(function () use ($request, $bid, $validated): void {
            $bid->fill([
                'project_id' => $validated['project_id'],
                'quotation_id' => $validated['quotation_id'] ?? null,
                'assigned_to' => $validated['assigned_to'] ?? null,
                'bid_scope_text_template_id' => $validated['bid_scope_text_template_id'] ?? null,
                'include_signature' => $validated['include_signature'] ?? $bid->include_signature,
                'scope_of_work_text' => $this->scopeOfWorkText($validated, $bid),
                ...$this->bidPageAttributes($request->user(), $validated, $bid),
            ])->save();

            $this->syncBidRelations($bid, $validated, $request->user());
        });

        if ($request->expectsJson()) {
            return response()->json(['document' => $this->bidPayload($bid->fresh())]);
        }

        return redirect()
            ->route('admin.bids.index', ['highlight' => $bid->uuid])
            ->with('success', 'Bid updated successfully.');
    }

    public function autosave(Request $request, Bid $bid): JsonResponse
    {
        abort_unless(
            BidAccess::canUpdate($request->user()) && BidAccess::canViewPage($request->user()),
            403,
        );

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:250000'],
            'print_layout_id' => ['nullable', 'integer', Rule::exists(PrintLayout::class, 'id')],
            'print_layout_version' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'layout_elements' => ['nullable', 'array'],
            'layout_elements.elements' => ['nullable', 'array', 'max:1000'],
            'layout_elements.header_height' => ['nullable', 'numeric', 'between:60,4000'],
            'layout_elements.header_background' => ['nullable', 'string', 'max:32'],
            'layout_elements.text_case' => ['nullable', 'string', 'max:20'],
        ]);

        $notes = BidApplicationText::sanitize($validated['notes'] ?? null);

        if (BidApplicationText::isEmpty($notes)) {
            $notes = null;
        }

        $bid->update([
            'notes' => $notes,
            ...array_intersect_key($validated, array_flip(['print_layout_id', 'print_layout_version'])),
            ...array_key_exists('layout_elements', $validated)
                ? ['layout_elements' => $this->storedLayoutElements($validated['layout_elements'])]
                : [],
        ]);

        return response()->json([
            'saved_at' => $bid->fresh()->updated_at?->toIso8601String(),
        ]);
    }

    public function destroy(Request $request, Bid $bid): RedirectResponse
    {
        abort_unless(BidAccess::canDelete($request->user()), 403);

        $bid->delete();

        return redirect()
            ->route('admin.bids.index')
            ->with('success', 'Bid removed successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedBid(Request $request, ?Bid $bid = null): array
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->dropHiddenBidSections($request, $user);
        }

        $validated = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists(Project::class, 'id')],
            'project_price_ids' => ['nullable', 'array'],
            'project_price_ids.*' => [
                'integer',
                'distinct',
                Rule::exists(ProjectPrice::class, 'id')->where(
                    fn ($query) => $query->where('project_id', $request->input('project_id')),
                ),
            ],
            'assigned_to' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'notes' => ['nullable', 'string', 'max:250000'],
            'bid_shipping_text_template_id' => [
                'nullable',
                'integer',
                Rule::exists(BidTextTemplate::class, 'id')->where(
                    'kind',
                    BidTextTemplate::KIND_SHIPPING,
                ),
            ],
            'print_layout_id' => ['nullable', 'integer', Rule::exists(PrintLayout::class, 'id')],
            'print_layout_version' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'layout_elements' => ['nullable', 'array'],
            'layout_elements.elements' => ['nullable', 'array', 'max:1000'],
            'layout_elements.header_height' => ['nullable', 'numeric', 'between:60,4000'],
            'layout_elements.header_background' => ['nullable', 'string', 'max:32'],
            'layout_elements.text_case' => ['nullable', 'string', 'max:20'],
            'include_signature' => ['sometimes', 'boolean'],
            'bid_scope_text_template_id' => [
                'nullable',
                'integer',
                Rule::exists(BidTextTemplate::class, 'id')->where(
                    'kind',
                    BidTextTemplate::KIND_SCOPE,
                ),
            ],
            'scope_of_work_text' => ['nullable', 'string', 'max:250000'],
            'stages' => ['array'],
            'stages.*.stage_type_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(BidStageType::class, 'id'),
            ],
            'stages.*.stage_date' => ['nullable', 'date'],
            'stages.*.notes' => ['nullable', 'string', 'max:2000'],
            'revisions' => ['array'],
            'revisions.*.id' => [
                'nullable',
                'integer',
                Rule::exists(BidRevision::class, 'id')->where(
                    fn ($query) => $bid
                        ? $query->where('bid_id', $bid->id)
                        : $query->whereRaw('0 = 1'),
                ),
            ],
            'revisions.*.number' => ['required', 'string', 'max:50', 'distinct'],
            'revisions.*.revision_date' => ['nullable', 'date'],
            'revisions.*.notes' => ['nullable', 'string', 'max:2000'],
            'scopes' => ['array'],
            'scopes.*.title_id' => [
                'nullable',
                'integer',
                Rule::exists(ProjectScopeType::class, 'id'),
            ],
            'scopes.*.scope_type' => [
                'nullable',
                'string',
                Rule::exists(ProjectScopeType::class, 'slug'),
            ],
            'scopes.*.notations' => ['nullable', 'string', 'max:250000'],
            'scopes.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.unit_bid' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.extended' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.products' => ['array'],
            'scopes.*.products.*.product_id' => [
                'nullable',
                'integer',
                Rule::exists(Product::class, 'id'),
            ],
            'scopes.*.products.*.service_id' => [
                'nullable',
                'integer',
                Rule::exists(Service::class, 'id'),
            ],
            'scopes.*.products.*.location' => ['nullable', 'string', 'max:255'],
            'scopes.*.products.*.description' => ['nullable', 'string', 'max:2000'],
            'scopes.*.products.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.products.*.unit_bid' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.products.*.extended' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.products.*.allocated_handling' => ['nullable', 'numeric', 'min:0'],
            'scopes.*.products.*.combined_price' => ['nullable', 'numeric', 'min:0'],
            'pricings' => ['array'],
            'pricings.*.name' => ['required', 'string', 'max:255'],
            'pricings.*.revision_date' => ['nullable', 'date'],
            'pricings.*.notes' => ['nullable', 'string', 'max:2000'],
            'pricings.*.items' => ['array'],
            'pricings.*.items.*.description' => ['nullable', 'string', 'max:255'],
            'pricings.*.items.*.pricing_basis' => ['nullable', 'string', 'max:2000'],
            'pricings.*.items.*.status_id' => [
                'nullable',
                'integer',
                Rule::exists(BidPricingStatus::class, 'id'),
            ],
            'pricings.*.items.*.amount' => ['nullable', 'numeric', 'min:0'],
            'quotation_id' => ['nullable', 'integer', Rule::exists(Quotation::class, 'id')],
        ]);

        if (! empty($validated['quotation_id'])) {
            $quotation = Quotation::query()->find($validated['quotation_id']);

            if ($quotation?->project_id
                && (int) $quotation->project_id !== (int) $validated['project_id']
            ) {
                throw ValidationException::withMessages([
                    'quotation_id' => 'That quotation belongs to a different project.',
                ]);
            }
        }

        if (array_key_exists('layout_elements', $validated)) {
            $validated['layout_elements'] = $this->storedLayoutElements($validated['layout_elements']);
        }

        return $validated;
    }

    /**
     * @param  array<int, array<string, mixed>>  $revisions
     */
    private function syncRevisions(Bid $bid, array $revisions, User $user): void
    {
        $revisions = collect($revisions)
            ->filter(fn (array $revision): bool => filled($revision['number'] ?? null))
            ->unique(fn (array $revision): string => strtolower(trim((string) $revision['number'])))
            ->values();

        $keptIds = [];

        foreach ($revisions as $revision) {
            $revisionId = (int) ($revision['id'] ?? 0);
            $existing = $revisionId > 0
                ? $bid->revisions()->whereKey($revisionId)->first()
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

            $created = $bid->revisions()->create([
                ...$attributes,
                'user_id' => $user->id,
            ]);
            $keptIds[] = $created->id;
        }

        $bid->revisions()
            ->when(
                $keptIds !== [],
                fn ($query) => $query->whereKeyNot($keptIds),
                fn ($query) => $query,
            )
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function syncBidRelations(Bid $bid, array $validated, User $user): void
    {
        if (array_key_exists('project_price_ids', $validated)) {
            $bid->projectPrices()->sync(
                collect($validated['project_price_ids'] ?? [])
                    ->map(fn (mixed $id): int => (int) $id)
                    ->filter(fn (int $id): bool => $id > 0)
                    ->unique()
                    ->values()
                    ->all(),
            );
        }

        if (array_key_exists('revisions', $validated) && BidAccess::canViewRevisions($user)) {
            $this->syncRevisions($bid, $validated['revisions'], $user);
        }

        $stageIds = [];

        if (array_key_exists('stages', $validated) && BidAccess::canViewStages($user)) {
        foreach (array_values($validated['stages']) as $index => $stage) {
            $record = BidStage::query()->create([
                'bid_id' => $bid->id,
                'bid_stage_type_id' => $stage['stage_type_id'],
                'stage_date' => $stage['stage_date'] ?: null,
                'notes' => $stage['notes'] ?? null,
                'sort_order' => $index,
            ]);
            $stageIds[] = $record->id;
        }

        BidStage::query()
            ->where('bid_id', $bid->id)
            ->whereNotIn('id', $stageIds)
            ->delete();
        }

        $scopeIds = [];

        foreach (array_values($validated['scopes'] ?? []) as $index => $scope) {
            $titleId = $this->resolvedScopeTitleId($scope);

            if (! $titleId) {
                continue;
            }

            $lines = $this->scopeProductLines($scope);

            $record = BidScope::query()->create([
                'bid_id' => $bid->id,
                'bid_scope_title_id' => $titleId,
                'notations' => $this->sanitizedScopeNotations($scope['notations'] ?? null),
                ...$this->rolledScopeAmounts($lines),
                'sort_order' => $index,
            ]);

            foreach ($lines as $productIndex => $item) {
                $catalogProduct = filled($item['product_id'] ?? null)
                    ? Product::query()->find($item['product_id'])
                    : null;
                $service = filled($item['service_id'] ?? null)
                    ? Service::query()->find($item['service_id'])
                    : null;
                $quantity = $this->nullableDecimal($item['quantity'] ?? null);
                $unitBid = $this->nullableDecimal($item['unit_bid'] ?? null);
                $allocated = $this->nullableDecimal($item['allocated_handling'] ?? null);
                $combined = $this->combinedPriceAmount($unitBid, $allocated)
                    ?? $this->nullableDecimal($item['combined_price'] ?? null);

                BidScopeProduct::query()->create([
                    'bid_scope_id' => $record->id,
                    'product_id' => filled($item['product_id'] ?? null) ? $item['product_id'] : null,
                    'service_id' => filled($item['service_id'] ?? null) ? $item['service_id'] : null,
                    'location' => filled($item['location'] ?? null) ? trim((string) $item['location']) : null,
                    'description' => $this->scopeLineDescription(
                        $item['description'] ?? null,
                        $catalogProduct,
                        $service,
                    ),
                    'quantity' => $quantity,
                    'unit_bid' => $unitBid,
                    'extended' => $this->scopeExtendedAmount(
                        $item['quantity'] ?? null,
                        $item['unit_bid'] ?? null,
                        $item['allocated_handling'] ?? null,
                        $combined,
                    ),
                    'allocated_handling' => $allocated,
                    'combined_price' => $combined,
                    'sort_order' => $productIndex,
                ]);
            }

            $scopeIds[] = $record->id;
        }

        BidScope::query()
            ->where('bid_id', $bid->id)
            ->whereNotIn('id', $scopeIds)
            ->delete();

        if (! array_key_exists('pricings', $validated)) {
            return;
        }

        $pricingIds = [];

        foreach (array_values($validated['pricings'] ?? []) as $index => $pricing) {
            $record = BidPricing::query()->create([
                'bid_id' => $bid->id,
                'name' => $pricing['name'],
                'revision_date' => $pricing['revision_date'] ?: null,
                'notes' => $pricing['notes'] ?? null,
                'sort_order' => $index,
            ]);

            foreach (array_values($pricing['items'] ?? []) as $itemIndex => $item) {
                $description = trim((string) ($item['description'] ?? ''));
                $pricingBasis = trim((string) ($item['pricing_basis'] ?? ''));
                $amount = $item['amount'] !== null && $item['amount'] !== ''
                    ? $item['amount']
                    : null;

                if ($description === '' && $pricingBasis === '' && $amount === null) {
                    continue;
                }

                BidPricingItem::query()->create([
                    'bid_pricing_id' => $record->id,
                    'description' => $description !== '' ? $description : 'Item',
                    'pricing_basis' => $pricingBasis !== '' ? $pricingBasis : null,
                    'bid_pricing_status_id' => $item['status_id'] ?: null,
                    'amount' => $amount,
                    'sort_order' => $itemIndex,
                ]);
            }

            $pricingIds[] = $record->id;
        }

        BidPricing::query()
            ->where('bid_id', $bid->id)
            ->whereNotIn('id', $pricingIds)
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $scope
     */
    private function resolvedScopeTitleId(array $scope): ?int
    {
        $titleId = isset($scope['title_id']) ? (int) $scope['title_id'] : 0;

        if ($titleId > 0) {
            $type = ProjectScopeType::query()->find($titleId);

            if ($type) {
                return $this->bidScopeTitleIdForName($type->name);
            }
        }

        $type = trim((string) ($scope['scope_type'] ?? ''));

        if ($type === '') {
            return null;
        }

        return $this->bidScopeTitleIdForName(Project::serviceTypeLabel($type));
    }

    private function bidScopeTitleIdForName(string $name): int
    {
        $existing = BidScopeTitle::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return $existing->id;
        }

        return BidScopeTitle::query()->create(['name' => $name])->id;
    }

    private function scopeTypeIdForTitle(?BidScopeTitle $title): ?int
    {
        if ($title === null || trim($title->name) === '') {
            return null;
        }

        return ProjectScopeType::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($title->name)])
            ->value('id');
    }

    private function sanitizedScopeNotations(mixed $notations): ?string
    {
        if (! is_string($notations) || trim($notations) === '') {
            return null;
        }

        if (strip_tags($notations) === $notations) {
            return trim($notations);
        }

        return BidApplicationText::sanitize($notations);
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return list<array<string, mixed>>
     */
    private function scopeProductLines(array $scope): array
    {
        $lines = array_values(array_filter(
            $scope['products'] ?? [],
            function (array $item): bool {
                return filled($item['description'] ?? null)
                    || filled($item['product_id'] ?? null)
                    || filled($item['service_id'] ?? null)
                    || filled($item['location'] ?? null)
                    || filled($item['quantity'] ?? null)
                    || filled($item['unit_bid'] ?? null)
                    || filled($item['allocated_handling'] ?? null)
                    || filled($item['combined_price'] ?? null);
            },
        ));

        if (count($lines) === 1) {
            if (($lines[0]['quantity'] ?? null) === null || ($lines[0]['quantity'] ?? '') === '') {
                $lines[0]['quantity'] = $scope['quantity'] ?? $lines[0]['quantity'] ?? null;
            }

            if (($lines[0]['unit_bid'] ?? null) === null || ($lines[0]['unit_bid'] ?? '') === '') {
                $lines[0]['unit_bid'] = $scope['unit_bid'] ?? $lines[0]['unit_bid'] ?? null;
            }
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{quantity: ?string, unit_bid: ?string, extended: ?string}
     */
    private function rolledScopeAmounts(array $lines): array
    {
        $quantitySum = 0.0;
        $extendedSum = 0.0;
        $hasQuantity = false;
        $hasExtended = false;
        $units = [];

        foreach ($lines as $item) {
            $quantity = $this->nullableDecimal($item['quantity'] ?? null);
            $unitBid = $this->nullableDecimal($item['unit_bid'] ?? null);
            $extended = $this->scopeExtendedAmount(
                $item['quantity'] ?? null,
                $item['unit_bid'] ?? null,
                $item['allocated_handling'] ?? null,
                $item['combined_price'] ?? null,
            );

            if ($quantity !== null) {
                $quantitySum += (float) $quantity;
                $hasQuantity = true;
            }

            if ($unitBid !== null) {
                $units[] = $unitBid;
            }

            if ($extended !== null) {
                $extendedSum += (float) $extended;
                $hasExtended = true;
            }
        }

        $uniqueUnits = array_values(array_unique($units));

        return [
            'quantity' => $hasQuantity ? number_format($quantitySum, 2, '.', '') : null,
            'unit_bid' => count($uniqueUnits) === 1 ? $uniqueUnits[0] : null,
            'extended' => $hasExtended ? number_format($extendedSum, 2, '.', '') : null,
        ];
    }

    private function nullableDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function scopeExtendedAmount(mixed $quantity, mixed $unitBid, mixed $allocatedHandling = null, mixed $combinedPrice = null): ?string
    {
        $combined = $this->combinedPriceAmount($unitBid, $allocatedHandling)
            ?? ($combinedPrice !== null && $combinedPrice !== ''
                ? number_format((float) $combinedPrice, 2, '.', '')
                : null);

        if ($combined === null) {
            return null;
        }

        $hasQuantity = $quantity !== null && $quantity !== '';

        if ($hasQuantity) {
            return number_format((float) $quantity * (float) $combined, 2, '.', '');
        }

        return $combined;
    }

    private function plainScopeNotations(mixed $notations): string
    {
        if (! is_string($notations)) {
            return '';
        }

        return trim(html_entity_decode(strip_tags($notations), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function scopeLineDescription(mixed $description, ?Product $product, ?Service $service): string
    {
        $typed = trim((string) $description);

        if ($typed !== '') {
            return $typed;
        }

        $parts = array_values(array_filter([
            $product?->name,
            $service?->name,
        ], fn (?string $value): bool => filled($value)));

        return $parts === [] ? 'Item' : implode(' — ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public function bidPayload(Bid $bid, bool $summary = false, ?User $user = null): array
    {
        $user ??= auth()->user();
        $showPage = $user instanceof User && BidAccess::canViewPage($user);
        $showStages = $user instanceof User && BidAccess::canViewStages($user);
        $showRevisions = $user instanceof User && BidAccess::canViewRevisions($user);
        $currentStage = $showStages ? $bid->stages->last() : null;
        $bid->loadMissing('quotation', 'assignee:id,name', 'revisions.user:id,name');

        if (! $summary) {
            $bid->loadMissing('projectPrices');
        }

        return [
            'id' => $bid->id,
            'uuid' => $bid->uuid,
            'notes' => $summary || ! $showPage ? null : BidApplicationText::sanitize($bid->notes),
            'bid_shipping_text_template_id' => $summary || ! $showPage ? null : $bid->bid_shipping_text_template_id,
            'bid_scope_text_template_id' => $summary ? null : $bid->bid_scope_text_template_id,
            'print_layout_id' => $summary || ! $showPage ? null : $bid->print_layout_id,
            'print_layout_version' => $summary || ! $showPage ? null : $bid->print_layout_version,
            'layout_elements' => $summary || ! $showPage ? null : $bid->layout_elements,
            'include_signature' => $bid->include_signature,
            'project_price_ids' => $summary
                ? []
                : $bid->projectPrices->pluck('id')->values()->all(),
            'scope_of_work_text' => $summary ? null : BidApplicationText::sanitize($bid->scope_of_work_text),
            'created_at' => $bid->created_at?->toDateString(),
            'updated_at' => $bid->updated_at?->toDateString(),
            'project' => [
                'id' => $bid->project?->id,
                'name' => $bid->project?->name,
                'project_number' => $bid->project?->project_number,
                'site_address' => $bid->project
                    ? BidApplicationText::formatAddress(
                        $bid->project->site_address_line_1,
                        $bid->project->site_address_line_2,
                        $bid->project->site_city,
                        $bid->project->site_state,
                        $bid->project->site_postal_code,
                        $bid->project->site_country,
                    )
                    : null,
                'contractors' => $bid->project?->contractors
                    ? $bid->project->contractors
                        ->map(fn ($contractor): array => [
                            'id' => $contractor->id,
                            'name' => $contractor->name,
                            'contact_name' => $contractor->contact_name,
                            'email' => $contractor->email,
                            'phone_number' => $contractor->phone_number,
                        ])
                        ->values()
                        ->all()
                    : [],
            ],
            'quotation' => $bid->quotation ? [
                'id' => $bid->quotation->id,
                'uuid' => $bid->quotation->uuid,
                'quotation_number' => $bid->quotation->quotation_number,
                'title' => $bid->quotation->title,
            ] : null,
            'assigned_to' => $bid->assigned_to,
            'assignee' => $bid->assignee
                ? [
                    'id' => $bid->assignee->id,
                    'name' => $bid->assignee->name,
                ]
                : null,
            'creator' => $summary ? null : [
                'id' => $bid->creator?->id,
                'name' => $bid->creator?->name,
            ],
            'current_stage' => $currentStage?->type?->name,
            'latest_total' => number_format($bid->latestTotal(), 2, '.', ''),
            'revisions' => $summary || ! $showRevisions
                ? []
                : $bid->revisions
                    ->map(fn (BidRevision $revision): array => [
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
            'stages' => $showStages
                ? $bid->stages
                ->map(fn (BidStage $stage): array => [
                    'id' => $stage->id,
                    'stage_type_id' => $stage->bid_stage_type_id,
                    'name' => $stage->type?->name,
                    'stage_date' => $stage->stage_date?->toDateString(),
                    'notes' => $summary ? null : $stage->notes,
                ])
                ->values()
                ->all()
                : [],
            'scopes' => $bid->scopes
                ->map(fn (BidScope $scope): array => [
                    'id' => $scope->id,
                    'title_id' => $this->scopeTypeIdForTitle($scope->title),
                    'name' => $scope->title?->name,
                    'notations' => $summary ? null : $scope->notations,
                    'quantity' => $scope->quantity,
                    'unit_bid' => $scope->unit_bid,
                    'extended' => $scope->extended,
                    'products' => $scope->products
                        ->map(fn (BidScopeProduct $product): array => [
                            'id' => $product->id,
                            'product_id' => $product->product_id,
                            'name' => $product->product?->name ?? $product->description,
                            'abbreviation' => $product->product?->abbreviation,
                            'kind' => $product->product?->kind,
                            'service_id' => $product->service_id,
                            'service_name' => $product->service?->name,
                            'location' => $product->location,
                            'description' => $product->description,
                            'quantity' => $product->quantity,
                            'unit_bid' => $product->unit_bid,
                            'extended' => $this->scopeExtendedAmount(
                                $product->quantity,
                                $product->unit_bid,
                                $product->allocated_handling,
                                $product->combined_price,
                            ) ?? $product->extended,
                            'allocated_handling' => $product->allocated_handling,
                            'combined_price' => $product->combined_price,
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'pricings' => $bid->pricings
                ->map(function (BidPricing $pricing) use ($summary): array {
                    $total = $pricing->items->sum(
                        fn (BidPricingItem $item): float => (float) ($item->amount ?? 0),
                    );

                    return [
                        'id' => $pricing->id,
                        'name' => $pricing->name,
                        'revision_date' => $pricing->revision_date?->toDateString(),
                        'notes' => $summary ? null : $pricing->notes,
                        'total' => number_format((float) $total, 2, '.', ''),
                        'items' => $summary
                            ? []
                            : $pricing->items
                                ->map(fn (BidPricingItem $item): array => [
                                    'id' => $item->id,
                                    'description' => $item->description,
                                    'pricing_basis' => $item->pricing_basis,
                                    'status_id' => $item->bid_pricing_status_id,
                                    'status_name' => $item->status?->name,
                                    'amount' => $item->amount,
                                ])
                                ->values()
                                ->all(),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{elements: list<array<string, mixed>>, header_height: float, header_background: string, text_case: string}|null
     */
    private function storedLayoutElements(mixed $design): ?array
    {
        if (! is_array($design)) {
            return null;
        }

        $height = is_numeric($design['header_height'] ?? null) ? (float) $design['header_height'] : 160;

        return [
            'elements' => DocumentLayoutElements::sanitize($design['elements'] ?? []),
            'header_height' => round(max(60, min(4000, $height)), 2),
            'header_background' => DocumentAppearance::normalize(
                is_string($design['header_background'] ?? null) ? $design['header_background'] : null,
                '#ffffff',
            ),
            'text_case' => DocumentTextCase::normalize(
                is_string($design['text_case'] ?? null) ? $design['text_case'] : null,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function shippingText(array $validated, ?Bid $bid = null): ?string
    {
        return $this->filledBidHtml($validated, 'notes', $bid);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function scopeOfWorkText(array $validated, ?Bid $bid = null): ?string
    {
        return $this->filledBidHtml($validated, 'scope_of_work_text', $bid);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function filledBidHtml(array $validated, string $field, ?Bid $bid = null): ?string
    {
        $project = Project::query()
            ->with(['contractors.contacts', 'scopes'])
            ->findOrFail($validated['project_id']);
        $company = Company::query()->where('is_active', true)->latest()->first();
        $scopeLines = collect($validated['scopes'] ?? [])
            ->map(function (array $scope): ?string {
                $title = isset($scope['title_id'])
                    ? ProjectScopeType::query()->find($scope['title_id'])?->name
                    : null;
                $name = $title
                    ?: (filled($scope['scope_type'] ?? null)
                        ? Project::serviceTypeLabel((string) $scope['scope_type'])
                        : null);

                if (! $name) {
                    return null;
                }

                $notes = $this->plainScopeNotations($scope['notations'] ?? null);

                return $notes !== '' ? $name.': '.$notes : $name;
            })
            ->filter()
            ->values()
            ->all();

        return BidApplicationText::fill(
            BidApplicationText::sanitize($validated[$field] ?? null),
            BidApplicationText::valuesFor(
                $project,
                $company,
                $scopeLines !== [] ? $scopeLines : null,
                $this->screenFieldValues($validated, $bid),
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    private function screenFieldValues(array $validated, ?Bid $bid = null): array
    {
        $lines = collect($validated['scopes'] ?? [])
            ->flatMap(fn (array $scope): array => $scope['products'] ?? [])
            ->filter(function (array $line): bool {
                return filled($line['description'] ?? null)
                    || filled($line['product_id'] ?? null)
                    || filled($line['service_id'] ?? null)
                    || filled($line['location'] ?? null)
                    || filled($line['quantity'] ?? null)
                    || filled($line['unit_bid'] ?? null)
                    || filled($line['allocated_handling'] ?? null)
                    || filled($line['combined_price'] ?? null);
            })
            ->values();

        $quantity = 0.0;
        $extended = 0.0;
        $materials = 0.0;
        $installation = 0.0;
        $combinedPrices = [];
        $unitPrices = [];
        $allocatedPrices = [];

        foreach ($lines as $line) {
            $lineQuantity = $this->nullableDecimal($line['quantity'] ?? null);
            $unitBid = $this->nullableDecimal($line['unit_bid'] ?? null);
            $allocated = $this->nullableDecimal($line['allocated_handling'] ?? null);
            $extendedAmount = $this->scopeExtendedAmount(
                $line['quantity'] ?? null,
                $line['unit_bid'] ?? null,
                $line['allocated_handling'] ?? null,
                $line['combined_price'] ?? null,
            );
            $combined = filled($line['combined_price'] ?? null)
                ? $this->nullableDecimal($line['combined_price'])
                : $this->combinedPriceAmount(
                    $line['unit_bid'] ?? null,
                    $line['allocated_handling'] ?? null,
                );

            if ($lineQuantity !== null) {
                $quantity += (float) $lineQuantity;
            }

            if ($extendedAmount !== null) {
                $extended += (float) $extendedAmount;
            }

            if ($unitBid !== null) {
                $unitPrices[$unitBid] = true;
                $materials += $lineQuantity !== null
                    ? (float) $lineQuantity * (float) $unitBid
                    : (float) $unitBid;
            }

            if ($allocated !== null) {
                $allocatedPrices[$allocated] = true;
                $installation += $lineQuantity !== null
                    ? (float) $lineQuantity * (float) $allocated
                    : (float) $allocated;
            }

            if ($combined !== null) {
                $combinedPrices[$combined] = true;
            }
        }

        $assigneeName = '';
        if (filled($validated['assigned_to'] ?? null)) {
            $assigneeName = (string) User::query()->find($validated['assigned_to'])?->name;
        }

        $quotationValues = BidApplicationText::quotationValues(null);
        if (filled($validated['quotation_id'] ?? null)) {
            $quotation = Quotation::query()->find($validated['quotation_id']);
            $quotationValues = BidApplicationText::quotationValues($quotation);
        }

        $itemCount = $lines->count();

        $grandTotal = $extended > 0 ? $this->formatUsd($extended) : '';
        $installationTotal = $installation > 0 ? $this->formatUsd($installation) : '';
        $bidDate = collect($validated['stages'] ?? [])->last()['stage_date'] ?? null;
        $bidDate = filled($bidDate) ? $bidDate : $bid?->created_at?->toDateString();

        return array_filter([
            'bid_date' => $bidDate ?? now()->toDateString(),
            'materials' => $materials > 0 ? $this->formatUsd($materials) : '',
            'allocation_install' => $installationTotal,
            'installation' => $installationTotal,
            'grand_total' => $grandTotal,
            'building_total' => $grandTotal,
            'combined_price' => count($combinedPrices) === 1
                ? $this->formatUsd((float) array_key_first($combinedPrices))
                : '',
            'latest_revision_total' => $grandTotal,
            'material_unit_price' => count($unitPrices) === 1
                ? $this->formatUsd((float) array_key_first($unitPrices))
                : '',
            'allocated_handling' => count($allocatedPrices) === 1
                ? $this->formatUsd((float) array_key_first($allocatedPrices))
                : '',
            'item_quantity' => $quantity > 0 ? $this->formatQuantity($quantity) : '',
            'item_count' => $itemCount > 0 ? (string) $itemCount : '',
            'authorized_representative' => $assigneeName,
            ...$quotationValues,
        ], fn (string $value): bool => $value !== '');
    }

    private function combinedPriceAmount(mixed $unitBid, mixed $allocatedHandling = null): ?string
    {
        $hasUnit = $unitBid !== null && $unitBid !== '';
        $hasAllocated = $allocatedHandling !== null && $allocatedHandling !== '';

        if (! $hasUnit && ! $hasAllocated) {
            return null;
        }

        return number_format(
            ($hasUnit ? (float) $unitBid : 0.0) + ($hasAllocated ? (float) $allocatedHandling : 0.0),
            2,
            '.',
            '',
        );
    }

    private function formatUsd(float $amount): string
    {
        return '$'.number_format($amount, 2, '.', ',');
    }

    private function formatQuantity(float $amount): string
    {
        return $amount == floor($amount)
            ? (string) (int) $amount
            : number_format($amount, 2, '.', '');
    }

    /**
     * @return array<string, mixed>
     */
    public function options(?User $user): array
    {
        $company = Company::query()->where('is_active', true)->latest()->first();

        return [
            ...PrintLayoutCatalog::forDocument('bid'),
            'projects' => Project::query()
                ->with(['scopes.product', 'scopes.service', 'contractors.contacts', 'prices'])
                ->orderBy('name')
                ->get()
                ->map(fn (Project $project): array => [
                    'id' => $project->id,
                    'name' => $project->name,
                    'project_number' => $project->project_number,
                    'customer_name' => $project->contractors->first()?->contact_name,
                    'customer_company' => $project->contractors->first()?->name,
                    'contractor_name' => $project->contractors->first()?->name,
                    ...BidApplicationText::contractorValues($project->contractors->first()),
                    'site_address' => BidApplicationText::formatAddress(
                        $project->site_address_line_1,
                        $project->site_address_line_2,
                        $project->site_city,
                        $project->site_state,
                        $project->site_postal_code,
                        $project->site_country,
                    ),
                    'estimated_start_date' => $project->estimated_start_date?->format('F j, Y'),
                    'estimated_end_date' => $project->estimated_end_date?->format('F j, Y'),
                    'site_state' => $project->site_state,
                    'prices' => $project->prices
                        ->map(fn (ProjectPrice $price): array => [
                            'id' => $price->id,
                            'label' => $price->label,
                            'amount' => $price->amount,
                        ])
                        ->values()
                        ->all(),
                    'scopes' => $project->scopes
                        ->map(fn ($scope): array => [
                            'type' => $scope->scope_type,
                            'name' => Project::serviceTypeLabel((string) $scope->scope_type),
                            'notes' => $scope->notes,
                            'product_id' => $scope->product_id,
                            'service_id' => $scope->service_id,
                        ])
                        ->values()
                        ->all(),
                ])
                ->all(),
            'stageTypes' => BidStageType::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (BidStageType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                ])
                ->all(),
            'scopeTitles' => ProjectScopeType::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (ProjectScopeType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                ])
                ->all(),
            'products' => Product::query()
                ->whereKindIn(Product::KINDS)
                ->with(['statePrices.taxState', 'productKind:id,name'])
                ->orderByKindName()
                ->orderBy('name')
                ->get()
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'abbreviation' => $product->abbreviation,
                    'kind' => $product->kind,
                    'description' => $product->description,
                    'price' => null,
                    'markup_percent' => null,
                    'sell_price' => $product->sellPriceForState(null),
                    'state_prices' => $product->statePrices
                        ->map(fn ($statePrice): array => [
                            'tax_state_id' => $statePrice->tax_state_id,
                            'tax_state' => $statePrice->taxState
                                ? [
                                    'id' => $statePrice->taxState->id,
                                    'name' => $statePrice->taxState->name,
                                    'rate' => $statePrice->taxState->rate === null
                                        ? null
                                        : (float) $statePrice->taxState->rate,
                                ]
                                : null,
                            'price' => $statePrice->price,
                            'markup_percent' => $statePrice->markup_percent,
                            'sell_price' => $product->sellPriceForState(
                                $statePrice->taxState?->name,
                            ),
                        ])
                        ->values()
                        ->all(),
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
            'pricingStatuses' => BidPricingStatus::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (BidPricingStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                ])
                ->all(),
            'scopeTextTemplates' => BidTextTemplate::query()
                ->where('kind', BidTextTemplate::KIND_SCOPE)
                ->orderBy('name')
                ->get(['id', 'uuid', 'name', 'body'])
                ->map(fn (BidTextTemplate $template): array => [
                    'id' => $template->id,
                    'uuid' => $template->uuid,
                    'name' => $template->name,
                    'body' => $template->body,
                ])
                ->all(),
            'shippingTextTemplates' => BidTextTemplate::query()
                ->where('kind', BidTextTemplate::KIND_SHIPPING)
                ->orderBy('name')
                ->get(['id', 'name', 'body'])
                ->map(fn (BidTextTemplate $template): array => [
                    'id' => $template->id,
                    'name' => $template->name,
                    'body' => $template->body,
                ])
                ->all(),
            'preBids' => PreBid::query()
                ->with(['project', 'assignee'])
                ->orderBy('name')
                ->get()
                ->map(fn (PreBid $preBid): array => [
                    'id' => $preBid->id,
                    'uuid' => $preBid->uuid,
                    'name' => $preBid->name,
                    'project_id' => $preBid->project_id ? (string) $preBid->project_id : '',
                    'project_name' => $preBid->project?->name,
                    'assigned_to' => $preBid->assigned_to ? (string) $preBid->assigned_to : '',
                    'assignee_name' => $preBid->assignee?->name,
                    'notes' => $preBid->notes ?? '',
                    'bid_shipping_text_template_id' => $preBid->bid_shipping_text_template_id ? (string) $preBid->bid_shipping_text_template_id : '',
                    'bid_scope_text_template_id' => $preBid->bid_scope_text_template_id ? (string) $preBid->bid_scope_text_template_id : '',
                    'scope_of_work_text' => $preBid->scope_of_work_text ?? '',
                    'scopes' => $preBid->scopes ?? [],
                    'stages' => $preBid->stages ?? [],
                    'revisions' => $preBid->revisions ?? [],
                    'pricings' => $preBid->pricings ?? [],
                ])
                ->all(),
            'textFields' => BidTextField::query()
                ->orderBy('name')
                ->get(['id', 'key', 'name', 'source', 'value'])
                ->map(fn (BidTextField $field): array => [
                    'id' => $field->id,
                    'key' => $field->key,
                    'name' => $field->name,
                    'source' => $field->source,
                    'value' => $field->value,
                ])
                ->all(),
            'company' => [
                'name' => $company?->name ?: 'Gateway Door Systems',
                'speciality' => $company?->speciality,
                'legal_name' => $company?->legal_name,
                'email' => $company?->email,
                'phone' => $company?->contact_phone_number ?: $company?->phone_number,
                'contact_phone' => $company?->contact_phone_number,
                'website' => $company?->website_url,
                'contact_url' => $company?->contact_url,
                'logo_url' => $company?->logo_path ? asset('storage/'.$company->logo_path) : null,
                'address' => $company
                    ? BidApplicationText::formatAddress(
                        $company->address_line_1,
                        $company->address_line_2,
                        $company->city,
                        $company->state,
                        $company->postal_code,
                        $company->country,
                    )
                    : '',
            ],
            'quotations' => $user && QuotationAccess::canView($user)
                ? Quotation::query()
                    ->with(['contractor:id,name', 'lineItems', 'revisions'])
                    ->latest()
                    ->limit(200)
                    ->get()
                    ->map(fn (Quotation $quotation): array => QuotationToBid::optionPayload($quotation))
                    ->values()
                    ->all()
                : [],
            'assignees' => User::query()
                ->whereHas('level', fn ($query) => $query->whereIn('name', [
                    UserLevel::SUPER_ADMIN,
                    UserLevel::ADMINISTRATOR,
                    UserLevel::ADMIN,
                    UserLevel::PROJECT_MANAGER,
                ]))
                ->visibleTo(auth()->user())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $assignee): array => [
                    'id' => $assignee->id,
                    'name' => $assignee->name,
                ])
                ->all(),
            'can' => [
                'create' => $user ? BidAccess::canCreate($user) : false,
                'update' => $user ? BidAccess::canUpdate($user) : false,
                'delete' => $user ? BidAccess::canDelete($user) : false,
                'viewPage' => $user ? BidAccess::canViewPage($user) : false,
                'viewStages' => $user ? BidAccess::canViewStages($user) : false,
                'viewRevisions' => $user ? BidAccess::canViewRevisions($user) : false,
            ],
        ];
    }

    private function listDocument(Request $request): BidListDocument
    {
        return new BidListDocument(
            bids: $this->bidListingQuery($request)->latest()->get(),
            company: DocumentLogo::company(),
            user: $request->user(),
            search: (string) $request->query('search', ''),
        );
    }

    public function bidListingQuery(Request $request): Builder
    {
        $search = (string) $request->query('search', '');

        return Bid::query()
            ->with([
                'project:id,name,project_number',
                'project.contractors.contacts',
                'assignee:id,name',
                'stages.type',
                'scopes.title',
                'scopes.products.product.productKind',
                'scopes.products.service',
                'pricings.items',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('notes', 'like', "%{$search}%")
                        ->orWhere('scope_of_work_text', 'like', "%{$search}%")
                        ->orWhereHas('project', function ($query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('project_number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('stages.type', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('scopes.title', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('scopes.products.product', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('scopes.products.service', function ($query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('scopes', function ($query) use ($search): void {
                            $query->where('notations', 'like', "%{$search}%");
                        });
                });
            });
    }

    /**
     * @param  Builder<Bid>  $query
     * @return array{stages: list<array{stage: string, count: int, total_amount: float, formatted_total: string}>, total_count: int, total_amount: float, formatted_total_amount: string}
     */
    private function bidStageSummary(Builder $query, ?User $user = null): array
    {
        if (! $user instanceof User || ! BidAccess::canViewStages($user)) {
            $count = (clone $query)->count();

            return [
                'stages' => [],
                'total_count' => $count,
                'total_amount' => 0,
                'formatted_total_amount' => '$0.00',
            ];
        }

        $allBids = (clone $query)->get();

        $stageGroups = $allBids
            ->groupBy(fn (Bid $bid): string => $bid->stages->last()?->type?->name ?: 'No stage');

        $sortedKeys = $stageGroups->keys()->sort(function (string $a, string $b): int {
            if ($a === 'No stage') {
                return 1;
            }
            if ($b === 'No stage') {
                return -1;
            }

            return strnatcasecmp($a, $b);
        });

        $stages = $sortedKeys->map(function (string $stageName) use ($stageGroups): array {
            /** @var Collection<int, Bid> $groupBids */
            $groupBids = $stageGroups->get($stageName, collect());
            $count = $groupBids->count();
            $totalAmount = round((float) $groupBids->sum(fn (Bid $bid): float => $bid->latestTotal()), 2);

            return [
                'stage' => $stageName,
                'count' => $count,
                'total_amount' => $totalAmount,
                'formatted_total' => '$'.number_format($totalAmount, 2),
            ];
        })->values()->all();

        $overallTotalAmount = round((float) $allBids->sum(fn (Bid $bid): float => $bid->latestTotal()), 2);

        return [
            'stages' => $stages,
            'total_count' => $allBids->count(),
            'total_amount' => $overallTotalAmount,
            'formatted_total_amount' => '$'.number_format($overallTotalAmount, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function bidPageAttributes(User $user, array $validated, ?Bid $bid = null): array
    {
        if (! BidAccess::canViewPage($user)) {
            return [];
        }

        return [
            'notes' => $this->shippingText($validated, $bid),
            'bid_shipping_text_template_id' => $validated['bid_shipping_text_template_id'] ?? null,
            'print_layout_id' => $validated['print_layout_id'] ?? null,
            'print_layout_version' => $validated['print_layout_version'] ?? $bid?->print_layout_version,
            'layout_elements' => array_key_exists('layout_elements', $validated)
                ? $validated['layout_elements']
                : $bid?->layout_elements,
        ];
    }

    private function dropHiddenBidSections(Request $request, User $user): void
    {
        if (! BidAccess::canViewPage($user)) {
            foreach (['notes', 'bid_shipping_text_template_id', 'print_layout_id', 'print_layout_version', 'layout_elements'] as $field) {
                $request->request->remove($field);
            }
        }

        if (! BidAccess::canViewStages($user)) {
            $request->request->remove('stages');
        }

        if (! BidAccess::canViewRevisions($user)) {
            $request->request->remove('revisions');
        }
    }
}
