<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserActivity;
use App\Models\UserActivityArchive;
use App\Services\UserActivityArchiver;
use App\Models\User;
use App\Support\UserViews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class UserActivityController extends Controller
{
    public function index(Request $request, UserActivityArchiver $archiver): Response
    {
        abort_unless($request->user()?->hasPermission('view-user-activity'), 403);

        $archiver->archive();

        if ($fromView = UserViews::activityPage($request)) {
            return Inertia::render('Admin/UserActivities/Index', $fromView);
        }

        $search = (string) $request->query('search', '');
        $viewingArchive = $request->boolean('archive');
        $query = $viewingArchive
            ? UserActivityArchive::query()
            : UserActivity::query();

        return Inertia::render('Admin/UserActivities/Index', [
            'filters' => [
                'search' => $search,
                'archive' => $viewingArchive,
            ],
            'archiveCount' => UserActivityArchive::query()->count(),
            'retentionMonths' => UserActivityArchiver::RETENTION_MONTHS,
            'stats' => [
                'total' => (clone $query)->count(),
                'logins' => (clone $query)
                    ->where('event_type', UserActivity::TYPE_LOGIN)
                    ->count(),
                'pageViews' => (clone $query)
                    ->where('event_type', UserActivity::TYPE_PAGE_VIEW)
                    ->count(),
                'recordActions' => (clone $query)
                    ->whereIn('event_type', [
                        UserActivity::TYPE_RECORD_CREATED,
                        UserActivity::TYPE_RECORD_UPDATED,
                        UserActivity::TYPE_RECORD_DELETED,
                    ])
                    ->count(),
            ],
            'activities' => $this->activityGroups($request, $query->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('event_type', 'like', "%{$search}%")
                        ->orWhere('action', 'like', "%{$search}%")
                        ->orWhere('page_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('route_name', 'like', "%{$search}%")
                        ->orWhere('path', 'like', "%{$search}%")
                        ->orWhereHas('user', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })),
        ]);
    }

    /**
     * @param  Builder<UserActivity>|Builder<UserActivityArchive>  $query
     */
    private function activityGroups(Request $request, Builder $query): LengthAwarePaginator
    {
        $perPage = 10;
        $page = max(1, (int) $request->query('page', 1));
        $summaries = (clone $query)
            ->select('user_id')
            ->selectRaw('COUNT(*) as events_count, MAX(occurred_at) as latest_at')
            ->groupBy('user_id')
            ->orderByDesc('latest_at')
            ->get();
        $users = User::query()
            ->whereIn('id', $summaries->pluck('user_id')->filter())
            ->get(['id', 'name', 'email', 'last_login_at'])
            ->keyBy('id');

        $groups = $summaries->forPage($page, $perPage)->values()->map(function (UserActivity|UserActivityArchive $summary) use ($query, $users): array {
            $events = (clone $query)
                ->when(
                    $summary->user_id === null,
                    fn (Builder $events) => $events->whereNull('user_id'),
                    fn (Builder $events) => $events->where('user_id', $summary->user_id),
                )
                ->latest('occurred_at')
                ->limit(40)
                ->get()
                ->map(fn (UserActivity|UserActivityArchive $activity): array => [
                    'id' => $activity->id,
                    'event_type' => $activity->event_type,
                    'action' => $activity->action,
                    'page_name' => $activity->page_name,
                    'description' => $activity->description,
                    'route_name' => $activity->route_name,
                    'method' => $activity->method,
                    'path' => $activity->path,
                    'url' => $activity->url,
                    'ip_address' => $activity->ip_address,
                    'user_agent' => $activity->user_agent,
                    'subject_type' => $activity->subject_type ? class_basename($activity->subject_type) : null,
                    'subject_id' => $activity->subject_id,
                    'occurred_at' => $activity->occurred_at?->format('m/d/Y g:i A'),
                    'metadata' => $activity->metadata,
                ]);
            $latest = $events->first();
            $user = $summary->user_id ? $users->get($summary->user_id) : null;

            return [
                'key' => $summary->user_id === null ? 'deleted' : (string) $summary->user_id,
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'last_login_at' => $user->last_login_at?->format('m/d/Y g:i A'),
                ] : null,
                'events_count' => (int) $summary->events_count,
                'latest_at' => $latest['occurred_at'] ?? null,
                'latest_action' => $latest['action'] ?? null,
                'latest_page' => $latest['page_name'] ?? null,
                'activities' => $events->all(),
            ];
        });

        return new LengthAwarePaginator(
            $groups->all(),
            $summaries->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }
}
