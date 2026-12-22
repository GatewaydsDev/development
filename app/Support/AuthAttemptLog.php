<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserActivityArchive;
use App\Support\AuthAttemptDetails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AuthAttemptLog
{
    public const KIND_ALL = 'all';

    public const KIND_LOGIN = 'login';

    public const KIND_PASSWORD_RESET = 'password_reset';

    public const VIEW = 'user_auth_attempt_listing';

    /**
     * @return array{authAttempts: LengthAwarePaginator, authStats: array<string, int>, authFilters: array{kind: string}}
     */
    public static function page(Request $request): array
    {
        $kind = self::kind($request);

        if (self::viewAvailable()) {
            $query = self::viewQuery($request, $kind);

            return [
                'authAttempts' => self::viewGroups($request, $query),
                'authStats' => self::viewStats($query),
                'authFilters' => [
                    'kind' => $kind,
                ],
            ];
        }

        $query = self::query($request, $kind);

        return [
            'authAttempts' => self::groups($request, $query),
            'authStats' => self::stats($query),
            'authFilters' => [
                'kind' => $kind,
            ],
        ];
    }

    public static function kind(Request $request): string
    {
        $kind = strtolower(trim((string) $request->query('auth_kind', self::KIND_ALL)));

        return in_array($kind, [self::KIND_LOGIN, self::KIND_PASSWORD_RESET], true)
            ? $kind
            : self::KIND_ALL;
    }

    public static function viewAvailable(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        $found = DB::select(
            'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
            ['public', self::VIEW],
        );

        return $found !== [];
    }

    private static function viewQuery(Request $request, string $kind): QueryBuilder
    {
        $search = (string) $request->query('search', '');
        $viewingArchive = $request->boolean('archive');
        $period = UserViews::activityPeriod($request);
        $types = match ($kind) {
            self::KIND_LOGIN => [UserActivity::TYPE_LOGIN],
            self::KIND_PASSWORD_RESET => [UserActivity::TYPE_PASSWORD_RESET],
            default => [UserActivity::TYPE_LOGIN, UserActivity::TYPE_PASSWORD_RESET],
        };

        $query = DB::table(self::VIEW)
            ->where('source', $viewingArchive ? 'archive' : 'live')
            ->whereIn('event_type', $types);

        UserViews::constrainActivityPeriod($query, $period['days'], true);

        if ($search !== '') {
            $query->where(function (QueryBuilder $query) use ($search): void {
                $query
                    ->where('event_type', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('page_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('user_name', 'like', "%{$search}%")
                    ->orWhere('user_email', 'like', "%{$search}%")
                    ->orWhere('identifier', 'like', "%{$search}%")
                    ->orWhereRaw('metadata::text like ?', ["%{$search}%"]);
            });
        }

        return $query;
    }

    /**
     * @return array<string, int>
     */
    private static function viewStats(QueryBuilder $query): array
    {
        $today = now()->startOfDay();
        $row = (clone $query)->reorder()->selectRaw(
            'COUNT(*) as total,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as logins,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as password_resets,
            SUM(CASE WHEN action = ? THEN 1 ELSE 0 END) as signed_in,
            SUM(CASE WHEN action = ? THEN 1 ELSE 0 END) as failed_sign_ins,
            SUM(CASE WHEN occurred_at >= ? THEN 1 ELSE 0 END) as today',
            [
                UserActivity::TYPE_LOGIN,
                UserActivity::TYPE_PASSWORD_RESET,
                'logged in',
                'failed sign-in',
                $today,
            ],
        )->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'logins' => (int) ($row->logins ?? 0),
            'password_resets' => (int) ($row->password_resets ?? 0),
            'signed_in' => (int) ($row->signed_in ?? 0),
            'failed_sign_ins' => (int) ($row->failed_sign_ins ?? 0),
            'today' => (int) ($row->today ?? 0),
        ];
    }

    private static function viewGroups(Request $request, QueryBuilder $query): LengthAwarePaginator
    {
        $perPage = 10;
        $page = max(1, (int) $request->query('auth_page', 1));
        $events = (clone $query)
            ->orderByDesc('occurred_at')
            ->get();

        $grouped = $events
            ->groupBy(fn (object $activity): string => (string) ($activity->group_key ?: 'unknown'))
            ->map(function (Collection $rows, string $key): array {
                $latest = $rows->first();
                $identifier = strtolower(trim((string) ($latest->identifier ?? '')));
                $userId = $latest->user_id ? (int) $latest->user_id : 0;

                return [
                    'key' => $key,
                    'user' => $userId > 0 ? [
                        'id' => $userId,
                        'name' => $latest->user_name,
                        'email' => $latest->user_email,
                        'last_login_at' => $latest->user_last_login_on,
                    ] : ($identifier !== '' ? [
                        'id' => 0,
                        'name' => $identifier,
                        'email' => $identifier,
                        'last_login_at' => null,
                    ] : null),
                    'events_count' => $rows->count(),
                    'latest_at' => $latest->occurred_on,
                    'latest_action' => $latest->action,
                    'latest_page' => $latest->page_name,
                    'latest_sort' => strtotime((string) $latest->occurred_at) ?: 0,
                    'activities' => $rows->take(40)->map(fn (object $activity): array => [
                        'id' => (int) $activity->id,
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
                        'subject_type' => $activity->subject_name ?: null,
                        'subject_id' => $activity->subject_id ? (int) $activity->subject_id : null,
                        'occurred_at' => $activity->occurred_on,
                        'metadata' => UserViews::json($activity->metadata) ?: null,
                        'details' => UserViews::json($activity->details ?? null) ?: null,
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('latest_sort')
            ->values();

        $pageRows = $grouped->forPage($page, $perPage)->values()->map(function (array $group): array {
            unset($group['latest_sort']);

            return $group;
        });

        return new LengthAwarePaginator(
            $pageRows->all(),
            $grouped->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
                'pageName' => 'auth_page',
            ],
        );
    }

    /**
     * @return Builder<UserActivity>|Builder<UserActivityArchive>
     */
    private static function query(Request $request, string $kind): Builder
    {
        $search = (string) $request->query('search', '');
        $viewingArchive = $request->boolean('archive');
        $period = UserViews::activityPeriod($request);
        $types = match ($kind) {
            self::KIND_LOGIN => [UserActivity::TYPE_LOGIN],
            self::KIND_PASSWORD_RESET => [UserActivity::TYPE_PASSWORD_RESET],
            default => [UserActivity::TYPE_LOGIN, UserActivity::TYPE_PASSWORD_RESET],
        };

        $query = ($viewingArchive
            ? UserActivityArchive::query()
            : UserActivity::query())
            ->whereIn('event_type', $types)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('event_type', 'like', "%{$search}%")
                        ->orWhere('action', 'like', "%{$search}%")
                        ->orWhere('page_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%")
                        ->orWhere(function (Builder $query) use ($search): void {
                            match (DB::getDriverName()) {
                                'pgsql' => $query->whereRaw('metadata::text like ?', ["%{$search}%"]),
                                default => $query->where('metadata', 'like', "%{$search}%"),
                            };
                        })
                        ->orWhereHas('user', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            });

        UserViews::constrainActivityPeriod($query, $period['days']);

        return $query;
    }

    /**
     * @param  Builder<UserActivity>|Builder<UserActivityArchive>  $query
     * @return array<string, int>
     */
    private static function stats(Builder $query): array
    {
        $today = now()->startOfDay();
        $row = (clone $query)->reorder()->selectRaw(
            'COUNT(*) as total,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as logins,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as password_resets,
            SUM(CASE WHEN action = ? THEN 1 ELSE 0 END) as signed_in,
            SUM(CASE WHEN action = ? THEN 1 ELSE 0 END) as failed_sign_ins,
            SUM(CASE WHEN occurred_at >= ? THEN 1 ELSE 0 END) as today',
            [
                UserActivity::TYPE_LOGIN,
                UserActivity::TYPE_PASSWORD_RESET,
                'logged in',
                'failed sign-in',
                $today,
            ],
        )->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'logins' => (int) ($row->logins ?? 0),
            'password_resets' => (int) ($row->password_resets ?? 0),
            'signed_in' => (int) ($row->signed_in ?? 0),
            'failed_sign_ins' => (int) ($row->failed_sign_ins ?? 0),
            'today' => (int) ($row->today ?? 0),
        ];
    }

    /**
     * @param  Builder<UserActivity>|Builder<UserActivityArchive>  $query
     */
    private static function groups(Request $request, Builder $query): LengthAwarePaginator
    {
        $perPage = 10;
        $page = max(1, (int) $request->query('auth_page', 1));
        $events = (clone $query)
            ->with(['user:id,name,email,last_login_at'])
            ->latest('occurred_at')
            ->get();

        $grouped = $events
            ->groupBy(fn (UserActivity|UserActivityArchive $activity): string => self::groupKey($activity))
            ->map(function (Collection $rows, string $key): array {
                /** @var UserActivity|UserActivityArchive $latest */
                $latest = $rows->first();
                $user = $latest->user;
                $identifier = self::identifier($latest);

                return [
                    'key' => $key,
                    'user' => $user instanceof User ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'last_login_at' => $user->last_login_at?->format('m/d/Y g:i A'),
                    ] : ($identifier !== '' ? [
                        'id' => 0,
                        'name' => $identifier,
                        'email' => $identifier,
                        'last_login_at' => null,
                    ] : null),
                    'events_count' => $rows->count(),
                    'latest_at' => $latest->occurred_at?->format('m/d/Y g:i A'),
                    'latest_action' => $latest->action,
                    'latest_page' => $latest->page_name,
                    'latest_sort' => $latest->occurred_at?->getTimestamp() ?? 0,
                    'activities' => $rows->take(40)->map(fn (UserActivity|UserActivityArchive $activity): array => [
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
                        'details' => AuthAttemptDetails::fromActivity($activity),
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('latest_sort')
            ->values();

        $pageRows = $grouped->forPage($page, $perPage)->values()->map(function (array $group): array {
            unset($group['latest_sort']);

            return $group;
        });

        return new LengthAwarePaginator(
            $pageRows->all(),
            $grouped->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
                'pageName' => 'auth_page',
            ],
        );
    }

    private static function groupKey(UserActivity|UserActivityArchive $activity): string
    {
        if ($activity->user_id) {
            return (string) $activity->user_id;
        }

        $identifier = self::identifier($activity);

        return $identifier !== '' ? 'email:'.$identifier : 'unknown';
    }

    private static function identifier(UserActivity|UserActivityArchive $activity): string
    {
        $metadata = is_array($activity->metadata) ? $activity->metadata : [];
        $value = $metadata['identifier'] ?? $metadata['email'] ?? $activity->user?->email ?? '';

        return strtolower(trim((string) $value));
    }
}
