<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\PermissionRealtime;
use App\Support\UserLevelAccess;
use App\Support\UserLevelConsolidation;
use App\Support\UserViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserLevelController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        return Inertia::render('Admin/UserLevels/Index', [
            'levels' => $this->withScopes($this->sortDirectory($this->applyModes(UserViews::levelDirectory() ?? $this->eloquentDirectory()))),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        return Inertia::render('Admin/UserLevels/Create', $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $level = new UserLevel;
        $attributes = $this->validatedLevel($request, $level);
        $level->fill($attributes);
        $level->sort_order = UserLevel::nextSortOrder($level->parent_id);
        $level->save();

        $message = $level->parent_id !== null && $request->input('return_to') === $level->parent?->uuid
            ? 'Subcategory added.'
            : 'User level created.';

        return redirect()
            ->route('admin.user-levels.index')
            ->with('success', $message);
    }

    public function show(Request $request, UserLevel $level): Response
    {
        $this->authorizeSuperAdmin($request);
        $row = UserViews::levelRecord($level->uuid);
        $source = $row ? $this->modelFromView($row) : $level->loadMissing('parent:id,uuid,name')->loadCount(['users', 'children']);
        $card = $row ? UserViews::levelCard($row) : $this->summary($level);

        return Inertia::render('Admin/UserLevels/Show', [
            'level' => $this->applyMode([
                ...$card,
                'scope' => $level->resolvedScope(),
                'deprecated' => (bool) $level->deprecated,
                'locked' => $level->isSuperAdminLevel() || (bool) $level->deprecated,
                'users' => $row ? $card['users'] : $this->usersPayload($level),
                'permission_groups' => $this->permissionGroups($source),
            ], $this->permissionFacts()),
        ]);
    }

    public function edit(Request $request, UserLevel $level): Response
    {
        $this->authorizeSuperAdmin($request);
        abort_if($level->isSuperAdminLevel() || $level->deprecated, 403);

        $row = UserViews::levelRecord($level->uuid);
        $source = $row ? $this->modelFromView($row) : $level->loadMissing('parent:id,uuid,name');
        $website = collect(config('access.permissions', []))
            ->keys()
            ->mapWithKeys(fn (string $permission): array => [$permission => $source->hasPermission($permission)])
            ->all();
        $mobile = collect(config('access.permissions', []))
            ->keys()
            ->mapWithKeys(fn (string $permission): array => [$permission => $source->hasMobilePermission($permission)])
            ->all();

        return Inertia::render('Admin/UserLevels/Edit', [
            ...$this->formOptions($level),
            'children' => $source->parent_id ? [] : $this->childLevels($level, $row),
            'level' => [
                'uuid' => $source->uuid,
                'name' => $source->name,
                'kind' => $source->parent_id ? 'subcategory' : 'category',
                'parent_uuid' => $row?->parent_uuid ?? $level->parent?->uuid ?? '',
                'scope' => $level->resolvedScope(),
                'permission_mode' => $source->permissionMode() === 'default' ? 'default' : 'override',
                'grant_mobile' => $website === $mobile,
                'permissions' => $website,
                'created_on' => $row?->created_on ?? $level->created_at?->format('m/d/Y'),
                'updated_on' => $row?->updated_on ?? $level->updated_at?->format('m/d/Y'),
            ],
        ]);
    }

    public function update(Request $request, UserLevel $level): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_if($level->isSuperAdminLevel() || $level->deprecated, 403);

        $previousParent = $level->parent_id;
        $level->fill($this->validatedLevel($request, $level));

        if ((int) ($previousParent ?? 0) !== (int) ($level->parent_id ?? 0)) {
            $level->sort_order = UserLevel::nextSortOrder($level->parent_id, $level->id);
        }

        $level->save();

        if ($level->wasChanged(['permissions', 'mobile_permissions'])) {
            PermissionRealtime::publishLevel($level);
        }

        return redirect()
            ->route('admin.user-levels.index')
            ->with('success', 'User level updated.');
    }

    public function destroy(Request $request, UserLevel $level): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        if ($level->isSuperAdminLevel() || $level->resolvedScope() === UserLevel::SCOPE_SYSTEM) {
            return back()->with('error', 'A locked system level cannot be deleted.');
        }

        if ($level->children()->exists()) {
            return back()->with('error', 'Delete the subcategories under this category first.');
        }

        if ($level->users()->exists()) {
            return back()->with('error', 'This level is assigned to users. Reassign them before deleting it.');
        }

        $level->delete();

        return redirect()
            ->route('admin.user-levels.index')
            ->with('success', 'User level deleted.');
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->bypassesPermissionChecks(), 403);
    }

    /**
     * @return Collection<string, array{mode: string, granted: int}>
     */
    private function permissionFacts(): Collection
    {
        return UserLevel::query()->get()->mapWithKeys(
            fn (UserLevel $level): array => [$level->uuid => [
                'mode' => $level->permissionMode(),
                'granted' => $level->grantedPermissionCount(),
            ]]
        );
    }

    /**
     * @param  list<array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    /**
     * @param  list<array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    private function withScopes(array $levels): array
    {
        $columns = ['uuid', 'name', 'scope', 'deprecated', 'parent_id'];

        if (Schema::hasColumn('user_levels', 'is_active')) {
            $columns[] = 'is_active';
        }

        $facts = UserLevel::query()->get($columns)->keyBy('uuid');

        $decorate = function (array $level) use ($facts, &$decorate): array {
            $model = $facts->get($level['uuid'] ?? '');
            $level['scope'] = $model?->resolvedScope() ?? ($level['scope'] ?? UserLevel::SCOPE_INTERNAL);
            $level['deprecated'] = (bool) ($model?->deprecated ?? false);
            $level['is_active'] = $model?->is_active !== false;
            $level['locked'] = (bool) ($level['locked'] ?? false) || $level['deprecated'] || UserLevel::isSuperAdminName($level['name'] ?? null);
            $level['children'] = collect($level['children'] ?? [])
                ->map(fn (array $child): array => $decorate($child))
                ->all();

            return $level;
        };

        return collect($levels)->map(fn (array $level): array => $decorate($level))->all();
    }

    private function applyModes(array $levels): array
    {
        $facts = $this->permissionFacts();

        return collect($levels)
            ->map(fn (array $level): array => $this->applyMode($level, $facts))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $level
     * @param  Collection<string, array{mode: string, granted: int}>  $facts
     * @return array<string, mixed>
     */
    private function applyMode(array $level, Collection $facts): array
    {
        $level['permission_mode'] = $facts[$level['uuid']]['mode'] ?? $level['permission_mode'];
        $level['granted_count'] = $facts[$level['uuid']]['granted'] ?? 0;
        $level['children'] = collect($level['children'] ?? [])
            ->map(function (array $child) use ($facts): array {
                $child['permission_mode'] = $facts[$child['uuid']]['mode'] ?? $child['permission_mode'];
                $child['granted_count'] = $facts[$child['uuid']]['granted'] ?? 0;

                return $child;
            })
            ->all();

        return $level;
    }

    /**
     * @return array{categories: list<array{uuid: string, name: string}>, permissions: list<array<string, mixed>>}
     */
    private function formOptions(?UserLevel $ignore = null): array
    {
        return [
            'categories' => UserViews::levelCategories($ignore?->uuid) ?? UserLevel::query()
                ->whereNull('parent_id')
                ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
                ->orderBy('name')
                ->get()
                ->reject(fn (UserLevel $level): bool => $level->isSuperAdminLevel())
                ->map(fn (UserLevel $level): array => [
                    'uuid' => $level->uuid,
                    'name' => $level->name,
                ])
                ->values()
                ->all(),
            'permissions' => UserLevelAccess::catalog(),
            'clientDenied' => UserLevel::CLIENT_DENIED,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedLevel(Request $request, UserLevel $level): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'scope' => ['nullable', Rule::in([UserLevel::SCOPE_SYSTEM, UserLevel::SCOPE_INTERNAL, UserLevel::SCOPE_CLIENT])],
            'kind' => ['required', 'in:category,subcategory'],
            'parent_uuid' => ['nullable', 'string', Rule::exists(UserLevel::class, 'uuid')],
            'permission_mode' => ['required', 'in:default,override'],
            'grant_mobile' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
        ]);

        $name = trim($validated['name']);
        UserLevelAccess::assertNameIsAvailable($name, $level->exists ? $level->id : null);

        $parent = null;

        if ($validated['kind'] === 'subcategory') {
            $parent = UserLevel::query()->where('uuid', $validated['parent_uuid'] ?? '')->first();

            if (! $parent || $parent->parent_id !== null || $parent->is($level) || $parent->isSuperAdminLevel()) {
                throw ValidationException::withMessages([
                    'parent_uuid' => 'Choose a category for this subcategory.',
                ]);
            }

            if ($level->exists && $level->children()->exists()) {
                throw ValidationException::withMessages([
                    'kind' => 'Move the subcategories out before this becomes a subcategory.',
                ]);
            }
        }

        $scope = $validated['scope'] ?? UserLevelConsolidation::classifyName($name, $parent?->name);

        if ($parent && $parent->resolvedScope() !== $scope) {
            throw ValidationException::withMessages([
                'scope' => 'A subcategory must use the same scope as its category.',
            ]);
        }

        if ($level->exists && $level->resolvedScope() === UserLevel::SCOPE_SYSTEM && $scope !== UserLevel::SCOPE_SYSTEM) {
            throw ValidationException::withMessages([
                'scope' => 'A locked system level keeps the system scope.',
            ]);
        }

        $attributes = [
            'name' => $name,
            'parent_id' => $parent?->id,
            'scope' => $scope,
        ];

        if ($validated['permission_mode'] === 'default') {
            $builtin = (new UserLevel(['name' => $name]))->builtInPermissions();

            if (! collect($builtin)->contains(true)) {
                throw ValidationException::withMessages([
                    'permission_mode' => 'This name has no built-in permissions. Choose override and select at least one.',
                ]);
            }

            $attributes['permissions'] = null;
            $attributes['mobile_permissions'] = null;

            return $attributes;
        }

        $website = UserLevelAccess::normalize(
            $validated['permissions'] ?? [],
            $scope === UserLevel::SCOPE_CLIENT ? UserLevel::CLIENT : $name,
        );

        if (! collect($website)->contains(true)) {
            throw ValidationException::withMessages([
                'permissions' => 'Select at least one permission.',
            ]);
        }

        $grantMobile = $request->boolean('grant_mobile');

        $attributes['permissions'] = $website;
        $attributes['mobile_permissions'] = UserLevelAccess::normalizeMobile($website, $grantMobile ? null : []);

        return $attributes;
    }

    /**
     * @return list<array{uuid: string, name: string, users_count: int, permission_mode: string, created_on: string|null}>
     */
    private function childLevels(UserLevel $level, ?object $row): array
    {
        $facts = $this->permissionFacts();

        if ($row) {
            return collect(UserViews::levelCard($row)['children'])
                ->map(fn (array $child): array => [
                    'uuid' => (string) $child['uuid'],
                    'name' => (string) $child['name'],
                    'users_count' => (int) $child['users_count'],
                    'permission_mode' => $facts[$child['uuid']]['mode'] ?? (string) $child['permission_mode'],
                    'granted_count' => $facts[$child['uuid']]['granted'] ?? 0,
                    'created_on' => $child['created_on'],
                ])
                ->all();
        }

        return $level->children()
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(fn (UserLevel $child): array => [
                'uuid' => $child->uuid,
                'name' => $child->name,
                'users_count' => (int) $child->users_count,
                'permission_mode' => $child->permissionMode(),
                'granted_count' => $child->grantedPermissionCount(),
                'created_on' => $child->created_at?->format('m/d/Y'),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(UserLevel $level): array
    {
        $level->loadMissing(['parent:id,uuid,name']);

        return [
            'uuid' => $level->uuid,
            'name' => $level->name,
            'kind' => $level->parent_id ? 'subcategory' : 'category',
            'locked' => $level->isSuperAdminLevel() || (bool) $level->deprecated,
            'scope' => $level->resolvedScope(),
            'deprecated' => (bool) $level->deprecated,
            'parent_name' => $level->parent?->name,
            'users_count' => (int) ($level->users_count ?? $level->users()->count()),
            'children_count' => (int) ($level->children_count ?? $level->children()->count()),
            'permission_mode' => $level->permissionMode(),
            'created_on' => $level->created_at?->format('m/d/Y'),
            'updated_on' => $level->updated_at?->format('m/d/Y'),
            'parent' => $level->parent ? [
                'uuid' => $level->parent->uuid,
                'name' => $level->parent->name,
            ] : null,
            'children' => $level->relationLoaded('children')
                ? $level->children->map(fn (UserLevel $child): array => $this->summary($child))->values()->all()
                : [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    private function sortDirectory(array $levels): array
    {
        $order = UserLevel::query()->pluck('sort_order', 'uuid');
        $sort = function (array $rows) use ($order): array {
            return collect($rows)
                ->sort(function (array $left, array $right) use ($order): int {
                    $rank = ((int) ($order[$left['uuid']] ?? 0)) <=> ((int) ($order[$right['uuid']] ?? 0));

                    return $rank !== 0 ? $rank : strnatcasecmp((string) $left['name'], (string) $right['name']);
                })
                ->values()
                ->all();
        };

        return collect($sort($levels))
            ->map(function (array $level) use ($sort): array {
                $level['children'] = $sort($level['children'] ?? []);

                return $level;
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eloquentDirectory(): array
    {
        return UserLevel::query()
            ->with(['children' => fn ($query) => $query->withCount('users')->orderBy('sort_order')->orderBy('name'), 'parent:id,uuid,name'])
            ->withCount('users')
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (UserLevel $level): array => $this->summary($level))
            ->values()
            ->all();
    }

    /**
     * @return list<array{group: string, permissions: list<array{name: string, description: string}>}>
     */
    private function permissionGroups(UserLevel $level): array
    {
        return collect(UserLevelAccess::catalog())
            ->filter(fn (array $permission): bool => $level->hasPermission($permission['key']))
            ->groupBy('group')
            ->map(fn ($permissions, string $group): array => [
                'group' => $group,
                'permissions' => $permissions->map(fn (array $permission): array => [
                    'name' => $permission['name'],
                    'description' => $permission['description'],
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{uuid: string, name: string, email: string|null, created_on: string|null}>
     */
    private function usersPayload(UserLevel $level): array
    {
        return $level->users()
            ->orderBy('name')
            ->get(['uuid', 'name', 'email', 'created_at'])
            ->map(fn (User $user): array => [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'created_on' => $user->created_at?->format('m/d/Y'),
            ])
            ->all();
    }

    private function modelFromView(object $row): UserLevel
    {
        $level = new UserLevel;
        $level->forceFill([
            'id' => (int) $row->id,
            'uuid' => $row->uuid,
            'name' => $row->name,
            'parent_id' => $row->parent_id === null ? null : (int) $row->parent_id,
            'permissions' => $this->jsonColumn($row->permissions),
            'mobile_permissions' => $this->jsonColumn($row->mobile_permissions),
        ]);
        $level->exists = true;

        return $level;
    }

    private function jsonColumn(mixed $value): ?array
    {
        if ($value === null || $value === 'null') {
            return null;
        }

        return UserViews::json($value);
    }
}
