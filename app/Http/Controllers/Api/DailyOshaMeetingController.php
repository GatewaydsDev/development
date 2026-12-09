<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDailyOshaMeetingAttendeeRequest;
use App\Http\Requests\StoreDailyOshaMeetingRequest;
use App\Http\Requests\UpdateDailyOshaMeetingRequest;
use App\Http\Resources\DailyOshaMeetingAttendeeResource;
use App\Http\Resources\DailyOshaMeetingResource;
use App\Models\DailyOshaMeeting;
use App\Models\DailyOshaMeetingAttendee;
use App\Models\OshaSection;
use App\Models\User;
use App\Services\DailyOshaMeetingWriter;
use App\Support\DailyOshaMeetingCrew;
use App\Support\DailyOshaMeetingViews;
use App\Support\EmployeeAccess;
use App\Support\OshaSectionAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Daily OSHA meetings for the Expo app.
 *
 * Example:
 * {
 *   "meeting_date": "2026-12-09",
 *   "meeting_time": "07:00",
 *   "project_id": 15,
 *   "foreman_id": 4,
 *   "osha_section_id": 8,
 *   "installation_type": "Overhead Doors",
 *   "notes": "Crew of four at the loading dock.",
 *   "attendees": [
 *     {
 *       "employee_id": 22,
 *       "employee_name": "Ana Silva",
 *       "signature_data": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==",
 *       "signed_at": "2026-12-09T07:05:00-05:00"
 *     }
 *   ]
 * }
 */
class DailyOshaMeetingController extends Controller
{
    public function __construct(private readonly DailyOshaMeetingWriter $meetings) {}

    public function crew(Request $request): JsonResponse
    {
        $user = $this->viewer($request);

        return response()->json([
            'data' => $this->crewFor($request, $user),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $page = DailyOshaMeetingViews::attachCrew(
            DailyOshaMeetingViews::filtered($request, $user)->paginate($perPage)->withQueryString(),
        );

        return DailyOshaMeetingResource::collection($page)
            ->additional(['can' => $this->abilities($user)])
            ->response();
    }

    public function store(StoreDailyOshaMeetingRequest $request): JsonResponse
    {
        $user = $this->viewer($request);
        $meeting = $this->meetings->create($request->validated(), $user);

        return (new DailyOshaMeetingResource($this->detail($meeting)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, DailyOshaMeeting $dailyOshaMeeting): JsonResponse
    {
        $this->viewer($request);
        $this->visible($request, $dailyOshaMeeting);

        return (new DailyOshaMeetingResource($this->detail($dailyOshaMeeting)))->response();
    }

    public function update(UpdateDailyOshaMeetingRequest $request, DailyOshaMeeting $dailyOshaMeeting): JsonResponse
    {
        $user = $this->viewer($request);
        $this->visible($request, $dailyOshaMeeting);
        $meeting = $this->meetings->update($dailyOshaMeeting, $request->validated(), $user);

        return (new DailyOshaMeetingResource($this->detail($meeting)))->response();
    }

    public function destroy(Request $request, DailyOshaMeeting $dailyOshaMeeting): JsonResponse
    {
        $user = $this->viewer($request);
        $this->visible($request, $dailyOshaMeeting);
        abort_unless(OshaSectionAccess::canManage($user), 403);
        $this->meetings->delete($dailyOshaMeeting);

        return response()->json(['deleted' => true]);
    }

    public function storeAttendee(StoreDailyOshaMeetingAttendeeRequest $request, DailyOshaMeeting $dailyOshaMeeting): JsonResponse
    {
        $this->viewer($request);
        $this->visible($request, $dailyOshaMeeting);
        $attendee = $this->meetings->addAttendee($dailyOshaMeeting, $request->validated());
        $row = DailyOshaMeetingViews::attendees()->where('id', $attendee->id)->first();

        return (new DailyOshaMeetingAttendeeResource($row ?? $attendee))
            ->response()
            ->setStatusCode(201);
    }

    public function destroyAttendee(Request $request, DailyOshaMeeting $dailyOshaMeeting, DailyOshaMeetingAttendee $attendee): JsonResponse
    {
        $this->viewer($request);
        $this->visible($request, $dailyOshaMeeting);
        $this->meetings->removeAttendee($dailyOshaMeeting, $attendee);

        return response()->json(['deleted' => true]);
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
     * @return list<array{employee_id: int, employee_name: string}>
     */
    private function crewFor(Request $request, User $user): array
    {
        $projectId = $request->integer('project_id');
        $date = trim((string) $request->query('date', ''));

        if ($projectId < 1 || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }

        return DailyOshaMeetingCrew::forProjectDate($user, $projectId, $date);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && OshaSectionAccess::canView($user), 403);

        return $user;
    }

    private function visible(Request $request, DailyOshaMeeting $meeting): void
    {
        $user = $request->user();

        if (
            $user instanceof User
            && EmployeeAccess::isForeman($user)
            && ! OshaSectionAccess::canManage($user)
            && (int) $meeting->foreman_id !== (int) $user->id
        ) {
            abort(404);
        }
    }

    /**
     * @return array{view: bool, record: bool, manage: bool}
     */
    private function abilities(User $user): array
    {
        return [
            'view' => true,
            'record' => OshaSectionAccess::canView($user),
            'manage' => OshaSectionAccess::canManage($user),
        ];
    }
}
