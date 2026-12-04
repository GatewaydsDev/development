<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\SamGovException;
use App\Http\Controllers\Controller;
use App\Models\SamGovOpportunity;
use App\Services\SamGov\SamGovApiService;
use App\Services\SamGov\SamGovOpportunitySync;
use App\Services\SamGov\SamGovQuota;
use App\Support\BidAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SamGovOpportunityController extends Controller
{
    /**
     * Columns used by the directory. The original JSON payload stays off this query.
     *
     * @var list<string>
     */
    private const LIST_COLUMNS = [
        'id',
        'notice_id',
        'title',
        'solicitation_number',
        'full_parent_path_name',
        'opportunity_type',
        'posted_date',
        'response_deadline',
        'place_of_performance_street',
        'place_of_performance_street2',
        'place_of_performance_city',
        'place_of_performance_state',
        'place_of_performance_zip',
        'resource_links',
        'naics_code',
        'ui_link',
    ];

    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    public function search(Request $request): Response
    {
        return $this->page($request);
    }

    public function show(Request $request, SamGovOpportunity $samGovOpportunity): Response
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        return Inertia::render('Admin/Government/Opportunities/Show', [
            'opportunity' => [
                ...$this->detail($samGovOpportunity),
                'scope_of_work' => $samGovOpportunity->scope_of_work,
                'scope_error' => session('scope_error'),
            ],
            'quota' => app(SamGovQuota::class)->status(),
        ]);
    }

    public function description(Request $request, SamGovOpportunity $samGovOpportunity, SamGovApiService $samGov): RedirectResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        if ($samGovOpportunity->scope_of_work !== null) {
            return back();
        }

        try {
            $samGovOpportunity->forceFill([
                'scope_of_work' => $samGov->noticeDescription((string) $samGovOpportunity->notice_id),
            ])->save();
        } catch (SamGovException $exception) {
            return back()->with('scope_error', $exception->getMessage());
        }

        return back();
    }

    public function sync(Request $request, SamGovOpportunitySync $sync): RedirectResponse
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        $validated = $request->validate([
            'posted_from' => ['required', 'date'],
            'posted_to' => ['required', 'date', 'after_or_equal:posted_from'],
        ]);

        $postedFrom = Carbon::parse($validated['posted_from'])->startOfDay();
        $postedTo = Carbon::parse($validated['posted_to'])->startOfDay();

        if ($postedFrom->copy()->addYear()->lt($postedTo)) {
            throw ValidationException::withMessages([
                'posted_to' => 'The posted date range cannot be longer than one year.',
            ]);
        }

        $result = $sync->run(
            $postedFrom->toDateString(),
            $postedTo->toDateString(),
        );

        if ($result['error'] !== null) {
            return back()->with('error', $result['error'])->withInput();
        }

        $message = "Imported {$result['imported']}, updated {$result['updated']}, and skipped {$result['skipped']}. SAM.gov reported {$result['total_records']} and {$result['deduplicated']} unique notices were saved.";

        return back()->with('success', $message);
    }

    private function page(Request $request): Response
    {
        abort_unless(BidAccess::canView($request->user()), 403);

        $quota = app(SamGovQuota::class)->status();

        $filters = $this->filters($request);
        $opportunities = $this->filtered($filters)
            ->paginate(10)
            ->withQueryString()
            ->through(fn (SamGovOpportunity $opportunity): array => $this->summary($opportunity));

        return Inertia::render('Admin/Government/Opportunities/Index', [
            'filters' => $filters,
            'summary' => $this->summaryCounts(),
            'opportunities' => $opportunities,
            'quota' => $quota,
            'states' => SamGovOpportunity::query()
                ->whereNotNull('place_of_performance_state')
                ->distinct()
                ->orderBy('place_of_performance_state')
                ->pluck('place_of_performance_state')
                ->values(),
            'types' => SamGovOpportunity::query()
                ->whereNotNull('opportunity_type')
                ->distinct()
                ->orderBy('opportunity_type')
                ->pluck('opportunity_type')
                ->values(),
        ]);
    }

    /**
     * @return array<string, string|null>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'keywords' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'size:2', 'alpha'],
            'type' => ['nullable', 'string', 'max:100'],
            'posted_from' => ['nullable', 'date'],
            'posted_to' => ['nullable', 'date', 'after_or_equal:posted_from'],
            'deadline_from' => ['nullable', 'date'],
            'deadline_to' => ['nullable', 'date', 'after_or_equal:deadline_from'],
            'naics' => ['nullable', 'string', 'max:20'],
            'sort' => ['nullable', 'string', Rule::in([
                'title',
                'solicitation_number',
                'agency',
                'type',
                'posted_date',
                'response_deadline',
                'location',
                'status',
            ])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
        ]);

        $filters = [
            'keywords' => $this->blank($validated['keywords'] ?? null),
            'state' => $this->blank($validated['state'] ?? null),
            'type' => $this->blank($validated['type'] ?? null),
            'posted_from' => $this->blank($validated['posted_from'] ?? null),
            'posted_to' => $this->blank($validated['posted_to'] ?? null),
            'deadline_from' => $this->blank($validated['deadline_from'] ?? null),
            'deadline_to' => $this->blank($validated['deadline_to'] ?? null),
            'naics' => $this->blank($validated['naics'] ?? null),
            'sort' => $validated['sort'] ?? 'posted_date',
            'direction' => $validated['direction'] ?? 'desc',
        ];

        if ($filters['state'] !== null) {
            $filters['state'] = strtoupper($filters['state']);
        }

        return $filters;
    }

    /**
     * @param  array<string, string|null>  $filters
     */
    private function filtered(array $filters): Builder
    {
        $query = SamGovOpportunity::query()->select(self::LIST_COLUMNS);
        $keywords = $filters['keywords'];

        if ($keywords !== null) {
            $like = '%'.addcslashes($keywords, '%_\\').'%';
            $query->where(function (Builder $query) use ($like): void {
                $query
                    ->where('title', 'like', $like)
                    ->orWhere('solicitation_number', 'like', $like)
                    ->orWhere('full_parent_path_name', 'like', $like)
                    ->orWhere('notice_id', 'like', $like)
                    ->orWhere('naics_code', 'like', $like)
                    ->orWhere('opportunity_type', 'like', $like);
            });
        }

        if ($filters['state'] !== null) {
            $query->where('place_of_performance_state', $filters['state']);
        }

        if ($filters['type'] !== null) {
            $query->where('opportunity_type', $filters['type']);
        }

        if ($filters['posted_from'] !== null) {
            $query->whereDate('posted_date', '>=', $filters['posted_from']);
        }

        if ($filters['posted_to'] !== null) {
            $query->whereDate('posted_date', '<=', $filters['posted_to']);
        }

        if ($filters['deadline_from'] !== null) {
            $query->whereDate('response_deadline', '>=', $filters['deadline_from']);
        }

        if ($filters['deadline_to'] !== null) {
            $query->whereDate('response_deadline', '<=', $filters['deadline_to']);
        }

        if ($filters['naics'] !== null) {
            $query->where('naics_code', 'like', addcslashes($filters['naics'], '%_\\').'%');
        }

        $direction = $filters['direction'] === 'asc' ? 'asc' : 'desc';

        match ($filters['sort']) {
            'title' => $query->orderBy('title', $direction),
            'solicitation_number' => $query->orderBy('solicitation_number', $direction),
            'agency' => $query->orderBy('full_parent_path_name', $direction),
            'type' => $query->orderBy('opportunity_type', $direction),
            'response_deadline' => $query->orderBy('response_deadline', $direction),
            'location' => $query->orderBy('place_of_performance_state', $direction)
                ->orderBy('place_of_performance_city', $direction),
            'status' => $query->orderByRaw(
                'case when response_deadline is null then 2 when response_deadline >= ? then 0 else 1 end '.$direction,
                [now()],
            ),
            default => $query->orderBy('posted_date', $direction),
        };

        return $query->orderBy('id', $direction);
    }

    /**
     * @return array<string, mixed>
     */
    private function summaryCounts(): array
    {
        return [
            'total' => SamGovOpportunity::query()->count(),
            'new' => SamGovOpportunity::query()
                ->where('posted_date', '>=', now()->subDays(7))
                ->count(),
            'upcoming_deadlines' => SamGovOpportunity::query()
                ->where('response_deadline', '>=', now())
                ->count(),
            'by_state' => SamGovOpportunity::query()
                ->selectRaw('place_of_performance_state as state, count(*) as total')
                ->groupBy('place_of_performance_state')
                ->orderByDesc('total')
                ->limit(8)
                ->get()
                ->map(fn (SamGovOpportunity $row): array => [
                    'state' => $row->state ?: 'Not listed',
                    'total' => (int) $row->total,
                ])
                ->values(),
            'recent' => SamGovOpportunity::query()
                ->select(self::LIST_COLUMNS)
                ->orderByDesc('posted_date')
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->map(fn (SamGovOpportunity $opportunity): array => $this->summary($opportunity))
                ->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(SamGovOpportunity $opportunity): array
    {
        return [
            'id' => $opportunity->id,
            'notice_id' => $opportunity->notice_id,
            'title' => $opportunity->title,
            'solicitation_number' => $opportunity->solicitation_number,
            'agency' => $opportunity->full_parent_path_name,
            'type' => $opportunity->opportunity_type,
            'posted_date' => $opportunity->posted_date?->toIso8601String(),
            'response_deadline' => $opportunity->response_deadline?->toIso8601String(),
            'location' => $opportunity->locationLabel(),
            'address' => $opportunity->addressLabel(),
            'document_count' => $opportunity->documentCount(),
            'state' => $opportunity->place_of_performance_state,
            'naics_code' => $opportunity->naics_code,
            'status' => $opportunity->statusLabel(),
            'sam_url' => $opportunity->publicUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(SamGovOpportunity $opportunity): array
    {
        $raw = $this->publicRaw($opportunity->raw_data);

        return [
            ...$this->summary($opportunity),
            'base_type' => $opportunity->base_type,
            'archive_date' => $opportunity->archive_date?->toIso8601String(),
            'set_aside' => $opportunity->set_aside,
            'classification_code' => $opportunity->classification_code,
            'place_of_performance_street' => $opportunity->place_of_performance_street,
            'place_of_performance_street2' => $opportunity->place_of_performance_street2,
            'place_of_performance_city' => $opportunity->place_of_performance_city,
            'place_of_performance_state' => $opportunity->place_of_performance_state,
            'place_of_performance_zip' => $opportunity->place_of_performance_zip,
            'ui_link' => $opportunity->ui_link,
            'resource_links' => $opportunity->resource_links ?? [],
            'last_synced_at' => $opportunity->last_synced_at?->toIso8601String(),
            'office' => [
                'city' => $this->text(data_get($raw, 'officeAddress.city')),
                'state' => $this->text(data_get($raw, 'officeAddress.state')),
                'zip' => $this->text(data_get($raw, 'officeAddress.zipcode') ?? data_get($raw, 'officeAddress.zip')),
            ],
            'raw_data' => $raw,
        ];
    }

    private function publicRaw(mixed $value): mixed
    {
        if (is_string($value)) {
            return SamGovException::redact($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        $clean = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match('/api[_-]?key/i', $key) === 1) {
                continue;
            }

            $clean[$key] = $this->publicRaw($item);
        }

        return $clean;
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' || strtolower($value) === 'null' ? null : $value;
    }

    private function blank(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
