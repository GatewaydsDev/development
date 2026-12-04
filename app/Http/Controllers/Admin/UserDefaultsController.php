<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Language;
use App\Models\UserLevel;
use App\Support\UserDefaults;
use App\Support\UserViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserDefaultsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Admin/Users/Defaults', [
            'defaults' => UserViews::defaultChoices() ?? UserDefaults::all(),
            'levels' => $this->levels(),
            'languages' => UserViews::languageChoices() ?? Language::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['nullable', 'string', Password::defaults()],
            'level_id' => ['nullable', 'integer', Rule::exists(UserLevel::class, 'id')],
            'language_id' => ['nullable', 'integer', Rule::exists(Language::class, 'id')],
        ]);

        UserDefaults::setPassword($validated['password'] ?? null);
        AppSetting::write('user_defaults.level_id', isset($validated['level_id']) ? (string) $validated['level_id'] : null);
        AppSetting::write('user_defaults.language_id', isset($validated['language_id']) ? (string) $validated['language_id'] : null);

        return back()->with('success', 'User defaults saved.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function levels(): array
    {
        $levels = UserViews::levelChoices();

        if ($levels === null) {
            $levels = UserLevel::query()
                ->with('parent:id,name')
                ->get(['id', 'name', 'parent_id'])
                ->map(fn (UserLevel $level): array => [
                    'id' => $level->id,
                    'name' => $level->name,
                    'parent_id' => $level->parent_id ? (int) $level->parent_id : null,
                    'parent_name' => $level->parent?->name,
                ])
                ->all();
        }

        return $this->orderedLevels(collect($levels)->map(function (array $level): array {
            $parentId = isset($level['parent_id']) && $level['parent_id'] !== null
                ? (int) $level['parent_id']
                : null;

            return [
                'id' => (int) $level['id'],
                'name' => $level['name'],
                'parent_id' => $parentId,
                'parent_name' => $level['parent_name'] ?? null,
                'kind' => $parentId ? 'subcategory' : 'category',
            ];
        }));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    private function orderedLevels(Collection $levels): array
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
}
