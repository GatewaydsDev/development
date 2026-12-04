<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserLevel;
use App\Support\PermissionRealtime;
use App\Support\UserLevelAccess;
use App\Support\UserViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $levels = $this->orderedLevels($records->map(fn (UserLevel $level): array => [
            'id' => $level->id,
            'uuid' => $level->uuid,
            'name' => $level->name,
            'parent_id' => $level->parent_id ? (int) $level->parent_id : null,
            'parent_name' => $level->getAttribute('parent_name') ?: $level->parent?->name,
            'kind' => $level->parent_id ? 'subcategory' : 'category',
            'locked' => $level->isSuperAdminLevel(),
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

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    private function orderedLevels(\Illuminate\Support\Collection $levels): array
    {
        $categories = $levels
            ->filter(fn (array $level): bool => $level['parent_id'] === null)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $children = $levels
            ->filter(fn (array $level): bool => $level['parent_id'] !== null)
            ->groupBy('parent_id');
        $ordered = [];
        $placed = [];

        foreach ($categories as $category) {
            $ordered[] = $category;
            $placed[$category['id']] = true;

            foreach ($children->get($category['id'], collect())->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) as $child) {
                $ordered[] = $child;
                $placed[$child['id']] = true;
            }
        }

        foreach ($levels->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) as $level) {
            if (! isset($placed[$level['id']])) {
                $ordered[] = $level;
            }
        }

        return array_values($ordered);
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
            ->map(fn (UserLevel $level): array => [
                'id' => $level->id,
                'uuid' => $level->uuid,
                'name' => $level->name,
                'parent_id' => $level->parent_id ? (int) $level->parent_id : null,
                'parent_name' => $level->getAttribute('parent_name') ?: $level->parent?->name,
                'kind' => $level->parent_id ? 'subcategory' : 'category',
                'locked' => $level->isSuperAdminLevel(),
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
            'levels' => $this->orderedLevels($levels),
            'selectedLevelId' => $this->selectedLevelId($request) ?? (is_array($defaultLevel) ? $defaultLevel['id'] : null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grant_mobile' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
        ]);

        $website = UserLevelAccess::normalize($validated['permissions'] ?? []);
        $grantMobile = filter_var($validated['grant_mobile'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $mobile = $grantMobile
            ? $website
            : array_map(static fn (): bool => false, $website);

        $level = UserLevelAccess::create($validated['name'], $website, $mobile);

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
                        $permission => $level->name === UserLevel::SUPER_SALES_MANAGER && in_array($permission, UserLevel::SALES_MANAGER_DENIED, true)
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
