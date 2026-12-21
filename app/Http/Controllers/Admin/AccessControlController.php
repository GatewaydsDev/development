<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserLevel;
use App\Support\PermissionRealtime;
use App\Support\UserLevelAccess;
use App\Support\UserViews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccessControlController extends Controller
{
    public function index(): Response
    {
        $total = count(config('access.permissions', []));

        $records = UserViews::accessLevels()
            ?? UserLevel::query()->with('parent:id,name')->withCount('users')->get();
        $levels = UserLevel::arrange($records
            ->reject(fn (UserLevel $level): bool => (bool) ($level->deprecated || $level->is_deprecated))
            ->map(fn (UserLevel $level): array => [
                'id' => $level->id,
                'uuid' => $level->uuid,
                'name' => $level->name,
                'parent_id' => $level->parent_id ? (int) $level->parent_id : null,
                'sort_order' => (int) ($level->sort_order ?? 0),
                'parent_name' => $level->getAttribute('parent_name') ?: $level->parent?->name,
                'kind' => $level->parent_id ? 'subcategory' : 'category',
                'locked' => $level->isSuperAdminLevel(),
                'client' => $level->isClientLevel(),
                'scope' => $level->resolvedScope(),
                'deprecated' => (bool) ($level->deprecated || $level->is_deprecated),
                'users_count' => $level->users_count,
                'permissions_count' => collect(config('access.permissions', []))
                    ->keys()
                    ->filter(fn (string $permission): bool => $level->hasPermission($permission))
                    ->count(),
                'mobile_count' => collect(config('access.permissions', []))
                    ->keys()
                    ->filter(fn (string $permission): bool => $level->hasMobilePermission($permission))
                    ->count(),
            ]));

        return Inertia::render('Admin/AccessControl/Index', [
            'levels' => $levels,
            'totalPermissions' => $total,
        ]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'levels' => ['required', 'array'],
            'levels.*.uuid' => ['required', 'uuid'],
            'levels.*.parent_uuid' => ['nullable', 'uuid'],
            'levels.*.sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        $records = UserLevel::query()->get()->keyBy('uuid');
        $submitted = collect($validated['levels']);

        if ($submitted->pluck('uuid')->unique()->count() !== $records->count() || $submitted->count() !== $records->count()) {
            return response()->json(['message' => 'Save the full list of levels.'], 422);
        }

        $parents = [];

        foreach ($submitted as $row) {
            $level = $records->get($row['uuid']);
            $parentUuid = $row['parent_uuid'] ?? null;

            if (! $level instanceof UserLevel) {
                return response()->json(['message' => 'That level was not found.'], 422);
            }

            if ($parentUuid !== null && ! $records->has($parentUuid)) {
                return response()->json(['message' => 'Choose a level that exists.'], 422);
            }

            if ($parentUuid === $row['uuid']) {
                return response()->json(['message' => 'A level cannot sit under itself.'], 422);
            }

            if ($level->isSuperAdminLevel() && $parentUuid !== null) {
                return response()->json(['message' => 'Super Admin stays at the top level.'], 422);
            }

            if ($parentUuid !== null && $records->get($parentUuid)?->isSuperAdminLevel()) {
                return response()->json(['message' => 'Levels cannot sit under Super Admin.'], 422);
            }

            $parents[$row['uuid']] = $parentUuid;
        }

        foreach ($parents as $uuid => $parentUuid) {
            $seen = [];
            $cursor = $parentUuid;

            while ($cursor !== null) {
                if ($cursor === $uuid || isset($seen[$cursor])) {
                    return response()->json(['message' => 'A level cannot sit under its own subcategory.'], 422);
                }

                $seen[$cursor] = true;
                $cursor = $parents[$cursor] ?? null;
            }
        }

        $childCounts = [];

        foreach ($parents as $parentUuid) {
            if ($parentUuid !== null) {
                $childCounts[$parentUuid] = ($childCounts[$parentUuid] ?? 0) + 1;
            }
        }

        foreach ($parents as $uuid => $parentUuid) {
            if ($parentUuid !== null && ($childCounts[$uuid] ?? 0) > 0) {
                return response()->json(['message' => 'Move its subcategories out before nesting this level.'], 422);
            }
        }

        DB::transaction(function () use ($submitted, $records): void {
            foreach ($submitted as $row) {
                $level = $records->get($row['uuid']);
                $parent = filled($row['parent_uuid'] ?? null) ? $records->get($row['parent_uuid']) : null;

                if (! $level instanceof UserLevel) {
                    continue;
                }

                $level->forceFill([
                    'parent_id' => $parent?->id,
                    'sort_order' => (int) $row['sort_order'],
                ])->save();
            }
        });

        return response()->json(['message' => 'Level order saved.']);
    }

    public function rename(Request $request, UserLevel $level): RedirectResponse
    {
        if ($level->isSuperAdminLevel()) {
            throw ValidationException::withMessages([
                'name' => 'Super Admin cannot be renamed.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        UserLevelAccess::assertNameIsAvailable($name, $level->id);
        $level->forceFill(['name' => $name])->save();

        return back()->with('success', 'User level renamed.');
    }

    public function destroy(UserLevel $level): RedirectResponse
    {
        if ($level->isSuperAdminLevel()) {
            return back()->with('error', 'Super Admin cannot be deleted.');
        }

        if ($level->children()->exists()) {
            return back()->with('error', 'Delete the subcategories under this level first.');
        }

        if ($level->users()->exists()) {
            return back()->with('error', 'This level is assigned to users. Reassign them before deleting it.');
        }

        $level->delete();

        return back()->with('success', 'User level deleted.');
    }

    public function edit(Request $request): Response
    {
        $configuredPermissions = collect(config('access.permissions', []));
        $singlePageByGroup = $configuredPermissions
            ->mapToGroups(fn (array $permission, string $key): array => [$permission['group'] => $key])
            ->map(function ($keys): ?string {
                $viewKeys = $keys->filter(
                    fn (string $key): bool => str_starts_with($key, 'view-'),
                );

                return $viewKeys->count() === 1 ? $viewKeys->first() : null;
            });

        $permissions = $configuredPermissions
            ->map(fn (array $permission, string $key): array => [
                'key' => $key,
                'name' => $permission['name'],
                'group' => $permission['group'],
                'description' => $permission['description'],
                'parent_key' => $permission['parent']
                    ?? (! str_starts_with($key, 'view-')
                        ? $singlePageByGroup->get($permission['group'])
                        : null),
            ])
            ->values()
            ->all();

        $records = UserViews::accessLevels()
            ?? UserLevel::query()->with('parent:id,name')->get();
        $levels = $records
            ->reject(fn (UserLevel $level): bool => (bool) ($level->deprecated || $level->is_deprecated))
            ->map(fn (UserLevel $level): array => [
                'id' => $level->id,
                'uuid' => $level->uuid,
                'name' => $level->name,
                'parent_id' => $level->parent_id ? (int) $level->parent_id : null,
                'sort_order' => (int) ($level->sort_order ?? 0),
                'parent_name' => $level->getAttribute('parent_name') ?: $level->parent?->name,
                'kind' => $level->parent_id ? 'subcategory' : 'category',
                'locked' => $level->isSuperAdminLevel(),
                'client' => $level->isClientLevel(),
                'scope' => $level->resolvedScope(),
                'deprecated' => (bool) ($level->deprecated || $level->is_deprecated),
                'permissions' => collect(config('access.permissions', []))
                    ->keys()
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => $level->hasPermission($permission),
                    ])
                    ->all(),
                'mobile_permissions' => collect(config('access.permissions', []))
                    ->keys()
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => $level->hasMobilePermission($permission),
                    ])
                    ->all(),
            ]);
        $defaultLevel = $levels->sortBy('id')->first(fn (array $level): bool => ! $level['locked'])
            ?? $levels->sortBy('id')->first();

        return Inertia::render('Admin/AccessControl/Edit', [
            'permissions' => $permissions,
            'levels' => UserLevel::arrange($levels),
            'clientDenied' => UserLevel::CLIENT_DENIED,
            'selectedLevelId' => $this->selectedLevelId($request) ?? (is_array($defaultLevel) ? $defaultLevel['id'] : null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_uuid' => ['nullable', 'string', Rule::exists(UserLevel::class, 'uuid')],
            'grant_mobile' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
        ]);

        $parent = null;

        if (filled($validated['parent_uuid'] ?? null)) {
            $parent = UserLevel::query()->where('uuid', $validated['parent_uuid'])->first();

            if (! $parent || $parent->parent_id !== null || $parent->isSuperAdminLevel()) {
                throw ValidationException::withMessages([
                    'parent_uuid' => 'Choose a top-level category for this level.',
                ]);
            }
        }

        $normalizeAs = ($parent && ($parent->isClientLevel() || $parent->name === UserLevel::CLIENT))
            ? UserLevel::CLIENT
            : $validated['name'];
        $website = UserLevelAccess::normalize($validated['permissions'] ?? [], $normalizeAs);
        $grantMobile = filter_var($validated['grant_mobile'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $mobile = $grantMobile
            ? $website
            : array_map(static fn (): bool => false, $website);

        $level = UserLevelAccess::create($validated['name'], $website, $mobile);
        $level->forceFill([
            'parent_id' => $parent?->id,
            'sort_order' => UserLevel::nextSortOrder($parent?->id, $level->id),
        ])->save();

        if (str_contains(url()->previous(), '/access-control')) {
            return redirect()
                ->route('admin.access-control.edit', ['level' => $level->uuid])
                ->with('success', 'User level created.');
        }

        return back()->with('success', 'User level created.');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'levels' => ['required', 'array'],
            'levels.*' => ['array'],
            'mobile_levels' => ['sometimes', 'array'],
            'mobile_levels.*' => ['array'],
        ]);

        $permissionKeys = collect(config('access.permissions', []))->keys();
        $saveMobile = array_key_exists('mobile_levels', $validated);

        UserLevel::query()
            ->get()
            ->each(function (UserLevel $level) use ($validated, $permissionKeys, $saveMobile): void {
                if ($level->isSuperAdminLevel()) {
                    $allGranted = $level->defaultPermissions();

                    $level->forceFill([
                        'permissions' => $allGranted,
                        'mobile_permissions' => $allGranted,
                    ])->save();

                    return;
                }

                $submittedPermissions = $validated['levels'][$level->id] ?? [];

                $permissions = $permissionKeys
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => ($level->name === UserLevel::SUPER_SALES_MANAGER && in_array($permission, UserLevel::SALES_MANAGER_DENIED, true))
                            || ($level->isClientLevel() && in_array($permission, UserLevel::CLIENT_DENIED, true))
                            ? false
                            : filter_var(
                                $submittedPermissions[$permission] ?? false,
                                FILTER_VALIDATE_BOOLEAN,
                            ),
                    ])
                    ->all();

                $attributes = [
                    'permissions' => $permissions,
                ];

                if ($saveMobile) {
                    $submittedMobile = $validated['mobile_levels'][$level->id] ?? [];

                    $attributes['mobile_permissions'] = $permissionKeys
                        ->mapWithKeys(fn (string $permission): array => [
                            $permission => ($permissions[$permission] ?? false) && filter_var(
                                $submittedMobile[$permission] ?? false,
                                FILTER_VALIDATE_BOOLEAN,
                            ),
                        ])
                        ->all();
                }

                $level->forceFill($attributes)->save();

                if ($level->wasChanged(['permissions', 'mobile_permissions'])) {
                    PermissionRealtime::publishLevel($level);
                }
            });

        return redirect()
            ->route('admin.access-control.index')
            ->with('success', 'Access control permissions updated successfully.');
    }

    private function selectedLevelId(Request $request): ?int
    {
        $identifier = $request->query('level');

        if (! is_string($identifier) || $identifier === '') {
            return null;
        }

        $level = UserLevel::query()
            ->where('uuid', $identifier)
            ->when(
                ctype_digit($identifier),
                fn ($query) => $query->orWhere('id', (int) $identifier),
            )
            ->first();

        return $level?->id;
    }
}
