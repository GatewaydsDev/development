<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\UserActivityLogger;
use App\Http\Requests\StoreDailyOshaMeetingRequest;
use App\Http\Requests\UpdateDailyOshaMeetingRequest;
use App\Http\Resources\DailyOshaMeetingResource;
use App\Models\DailyOshaMeeting;
use App\Models\DailyOshaMeetingAttendee;
use App\Models\Employee;
use App\Models\OshaSection;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\DailyOshaMeetingWriter;
use App\Support\DailyOshaMeetingCrew;
use App\Support\DailyOshaMeetingViews;
use App\Support\EmployeeAccess;
use App\Support\OshaSectionAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DailyOshaMeetingController extends Controller
{
    public function __construct(private readonly DailyOshaMeetingWriter $meetings) {}

    public function index(Request $request): Response
    {
        $user = $this->viewer($request);
        $meetings = DailyOshaMeetingViews::attachCrew(
            DailyOshaMeetingViews::filtered($request, $user)->paginate(10)->withQueryString(),
        )->through(fn (object $row): array => (new DailyOshaMeetingResource($row))->resolve());

        return Inertia::render('Admin/OshaMeetings/Index', [
            'filters' => [
                'search' => trim((string) $request->query('search', '')),
                'date' => trim((string) $request->query('date', '')),
                'project_id' => (string) $request->query('project_id', ''),
                'installation_type' => trim((string) $request->query('installation_type', '')),
            ],
            'meetings' => $meetings,
            'projects' => $this->projects(),
            'installationTypes' => OshaSection::INSTALLATION_TYPES,
            'canManage' => OshaSectionAccess::canManage($user),
        ]);
    }

    public function crew(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $projectId = $request->integer('project_id');
        $date = trim((string) $request->query('date', ''));

        if ($projectId < 1 || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => DailyOshaMeetingCrew::forProjectDate($user, $projectId, $date),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $this->viewer($request);

        return Inertia::render('Admin/OshaMeetings/Create', $this->formOptions($user));
    }

    public function store(StoreDailyOshaMeetingRequest $request): RedirectResponse
    {
        $meeting = $this->meetings->create($request->validated(), $request->user());

        return redirect()
            ->route('admin.osha-meetings.index')
            ->with('success', 'Daily OSHA meeting saved.');
    }

    public function show(Request $request, DailyOshaMeeting $dailyOshaMeeting): Response
    {
        $user = $this->viewer($request);
        $this->visible($user, $dailyOshaMeeting);

        return Inertia::render('Admin/OshaMeetings/Show', [
            'meeting' => (new DailyOshaMeetingResource($this->detail($dailyOshaMeeting)))->resolve(),
            'canManage' => OshaSectionAccess::canManage($user),
        ]);
    }

    public function edit(Request $request, DailyOshaMeeting $dailyOshaMeeting): Response
    {
        $user = $this->viewer($request);
        $this->visible($user, $dailyOshaMeeting);

        return Inertia::render('Admin/OshaMeetings/Edit', [
            'meeting' => (new DailyOshaMeetingResource($this->detail($dailyOshaMeeting)))->resolve(),
            ...$this->formOptions($user),
        ]);
    }

    public function update(UpdateDailyOshaMeetingRequest $request, DailyOshaMeeting $dailyOshaMeeting): RedirectResponse
    {
        $user = $this->viewer($request);
        $this->visible($user, $dailyOshaMeeting);
        $this->meetings->update($dailyOshaMeeting, $request->validated(), $user);

        return redirect()
            ->route('admin.osha-meetings.index')
            ->with('success', 'Daily OSHA meeting updated.');
    }

    public function destroy(Request $request, DailyOshaMeeting $dailyOshaMeeting): RedirectResponse
    {
        $user = $this->viewer($request);
        $this->visible($user, $dailyOshaMeeting);
        abort_unless(OshaSectionAccess::canManage($user), 403);
        $this->meetings->delete($dailyOshaMeeting);

        return redirect()
            ->route('admin.osha-meetings.index')
            ->with('success', 'Daily OSHA meeting deleted.');
    }

    private function detail(DailyOshaMeeting $meeting): object
    {
        $row = DailyOshaMeetingViews::listing()->where('id', $meeting->id)->first();
        abort_unless($row, 404);
        $row->attendees = DailyOshaMeetingViews::attendees()
            ->where('daily_osha_meeting_id', $meeting->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
        $section = OshaSection::query()->with('category:id,name')->find($meeting->osha_section_id);

        if ($section instanceof OshaSection) {
            $row->topic = $section->toPayload(full: true);
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(User $user): array
    {
        $foreman = EmployeeAccess::isForeman($user) && ! OshaSectionAccess::canManage($user);

        return [
            'projects' => $this->projects(),
            'foremen' => $this->foremen(),
            'topics' => OshaSection::query()
                ->active()
                ->orderBy('title')
                ->get(['id', 'title', 'osha_code', 'installation_types'])
                ->map(fn (OshaSection $section): array => [
                    'id' => $section->id,
                    'title' => $section->title,
                    'osha_code' => $section->osha_code,
                    'installation_types' => array_values($section->installation_types ?? []),
                ])
                ->all(),
            'employees' => EmployeeAccess::scopeVisibleEmployees(
                Employee::query()->where('employment_status', Employee::STATUS_ACTIVE)->orderBy('first_name')->orderBy('last_name'),
                $user,
            )->get(['id', 'first_name', 'last_name'])->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => $employee->fullName(),
            ])->all(),
            'installationTypes' => OshaSection::INSTALLATION_TYPES,
            'lockForeman' => $foreman,
            'currentUserId' => $user->id,
        ];
    }

    /**
     * @return list<array{id: int, project_number: string|null, name: string}>
     */
    private function projects(): array
    {
        return Project::query()
            ->orderBy('name')
            ->get(['id', 'project_number', 'name'])
            ->map(fn (Project $project): array => [
                'id' => $project->id,
                'project_number' => $project->project_number,
                'name' => $project->name,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function foremen(): array
    {
        return User::query()
            ->whereHas('level', fn ($query) => $query->where('name', UserLevel::FOREMAN))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->all();
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && OshaSectionAccess::canView($user), 403);

        return $user;
    }

    public function signature(DailyOshaMeeting $dailyOshaMeeting, DailyOshaMeetingAttendee $attendee): \Illuminate\Http\Response
    {
        abort_unless(request()->user()?->can('view', $dailyOshaMeeting), 404);
        abort_unless((int) $attendee->daily_osha_meeting_id === (int) $dailyOshaMeeting->id, 404);

        $value = (string) $attendee->signature_data;

        if (! preg_match('#\Adata:(image/[a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+/=\r\n]+)\z#', $value, $matches)) {
            abort(404);
        }

        $binary = base64_decode($matches[2], true);
        abort_if($binary === false || $binary === '', 404);
        app(UserActivityLogger::class)->logFileAccess(request()->user(), request(), 'preview', $attendee);

        return response($binary, 200, [
            'Content-Type' => $matches[1],
            'Content-Disposition' => 'inline; filename="signature"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function visible(User $user, DailyOshaMeeting $meeting): void
    {
        abort_unless($user->can('view', $meeting), 404);
    }
}
