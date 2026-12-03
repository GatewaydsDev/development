<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\UserLevelAccess;
use App\Support\UserViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'levels' => UserViews::levelDirectory() ?? $this->eloquentDirectory(),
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
        $level->fill($attributes)->save();

        return redirect()
            ->route('admin.user-levels.show', $level)
            ->with('success', 'User level created.');
    }

    public function show(Request $request, UserLevel $level): Response
    {
        $this->authorizeSuperAdmin($request);
        $row = UserViews::levelRecord($level->uuid);
        $source = $row ? $this->modelFromView($row) : $level->loadMissing('parent:id,uuid,name')->loadCount(['users', 'children']);
        $card = $row ? UserViews::levelCard($row) : $this->summary($level);

        return Inertia::render('Admin/UserLevels/Show', [
            'level' => [
                ...$card,
                'users' => $row ? $card['users'] : $this->usersPayload($level),
                'permission_groups' => $this->permissionGroups($source),
            ],
        ]);
    }

    public function edit(Request $request, UserLevel $level): Response
    {
        $this->authorizeSuperAdmin($request);
        abort_if($level->isSuperAdminLevel(), 403);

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
            'level' => [
                'uuid' => $source->uuid,
                'name' => $source->name,
                'kind' => $source->parent_id ? 'subcategory' : 'category',
                'parent_uuid' => $row?->parent_uuid ?? $level->parent?->uuid ?? '',
                'permission_mode' => $row?->permission_mode ?? ($source->usesDefaultPermissions() ? 'default' : 'override'),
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
        abort_if($level->isSuperAdminLevel(), 403);

        $level->fill($this->validatedLevel($request, $level))->save();

        return redirect()
            ->route('admin.user-levels.show', $level)
            ->with('success', 'User level updated.');
    }

    public function destroy(Request $request, UserLevel $level): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        if ($level->isSuperAdminLevel()) {
            return back()->with('error', 'Super Admin cannot be deleted.');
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
        abort_unless($request->user()?->isSuperAdmin(), 403);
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedLevel(Request $request, UserLevel $level): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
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

        $attributes = [
            'name' => $name,
            'parent_id' => $parent?->id,
        ];

        if ($validated['permission_mode'] === 'default') {
            $attributes['permissions'] = null;
            $attributes['mobile_permissions'] = null;

            return $attributes;
        }

        $website = UserLevelAccess::normalize($validated['permissions'] ?? []);
        $grantMobile = $request->boolean('grant_mobile');

        $attributes['permissions'] = $website;
        $attributes['mobile_permissions'] = UserLevelAccess::normalizeMobile($website, $grantMobile ? null : []);

        return $attributes;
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
            'locked' => $level->isSuperAdminLevel(),
            'parent_name' => $level->parent?->name,
            'users_count' => (int) ($level->users_count ?? $level->users()->count()),
            'children_count' => (int) ($level->children_count ?? $level->children()->count()),
            'permission_mode' => $level->usesDefaultPermissions() ? 'default' : 'override',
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
     * @return list<array<string, mixed>>
     */
    private function eloquentDirectory(): array
    {
        return UserLevel::query()
            ->with(['children' => fn ($query) => $query->withCount('users')->orderBy('name'), 'parent:id,uuid,name'])
            ->withCount('users')
            ->whereNull('parent_id')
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
};
