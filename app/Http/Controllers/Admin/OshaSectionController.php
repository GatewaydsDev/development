<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OshaCategory;
use App\Models\OshaSection;
use App\Models\OshaSectionPresentation;
use App\Models\User;
use App\Support\OshaSectionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OshaSectionController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->viewer($request);
        $canManage = OshaSectionAccess::canManage($user);
        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $installation = trim((string) $request->query('installation', ''));
        $status = (string) $request->query('status', '');

        if (! $canManage) {
            $status = 'active';
        }

        $sections = OshaSection::query()
            ->with('category:id,name')
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when(ctype_digit($category), fn ($query) => $query->where('osha_category_id', (int) $category))
            ->when(in_array($installation, OshaSection::INSTALLATION_TYPES, true), fn ($query) => $query->whereJsonContains('installation_types', $installation))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('osha_code', 'like', "%{$search}%")
                        ->orWhere('installation_types', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($query) => $query->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('title')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (OshaSection $section): array => $section->toPayload());

        return Inertia::render('Admin/OshaSections/Index', [
            'filters' => [
                'search' => $search,
                'category' => $category,
                'installation' => $installation,
                'status' => $status,
            ],
            'categories' => $this->categories(),
            'installationTypes' => OshaSection::INSTALLATION_TYPES,
            'canManage' => $canManage,
            'sections' => $sections,
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless(OshaSectionAccess::canManage($request->user()), 403);

        return Inertia::render('Admin/OshaSections/Create', [
            'categories' => $this->categories(),
            'installationTypes' => OshaSection::INSTALLATION_TYPES,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        abort_unless(OshaSectionAccess::canManage($request->user()), 403);

        $name = trim((string) $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ])['name']);

        OshaCategory::findOrCreateByName($name);

        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(OshaSectionAccess::canManage($user), 403);

        $section = OshaSection::create($this->attributes($request, $user, creating: true));

        return redirect()
            ->route('admin.osha-sections.show', $section)
            ->with('success', 'OSHA safety topic created.');
    }

    public function show(Request $request, OshaSection $oshaSection): Response
    {
        $user = $this->viewer($request);
        abort_unless($oshaSection->is_active || OshaSectionAccess::canManage($user), 404);

        $oshaSection->load([
            'category:id,name',
            'creator:id,name',
            'updater:id,name',
            'presentations' => fn ($query) => $query
                ->with('user:id,name')
                ->latest('presented_on')
                ->latest('id')
                ->limit(10),
        ]);

        $presentedToday = $oshaSection->presentations()
            ->where('user_id', $user->id)
            ->whereDate('presented_on', today())
            ->exists();

        return Inertia::render('Admin/OshaSections/Show', [
            'section' => $oshaSection->toPayload(full: true) + [
                'presented_today' => $presentedToday,
            ],
            'canManage' => OshaSectionAccess::canManage($user),
        ]);
    }

    public function edit(Request $request, OshaSection $oshaSection): Response
    {
        abort_unless(OshaSectionAccess::canManage($request->user()), 403);

        $oshaSection->load('category:id,name');

        return Inertia::render('Admin/OshaSections/Edit', [
            'section' => $oshaSection->toPayload(full: true),
            'categories' => $this->categories(),
            'installationTypes' => OshaSection::INSTALLATION_TYPES,
        ]);
    }

    public function update(Request $request, OshaSection $oshaSection): RedirectResponse
    {
        $user = $request->user();
        abort_unless(OshaSectionAccess::canManage($user), 403);

        $oshaSection->update($this->attributes($request, $user));

        return redirect()
            ->route('admin.osha-sections.show', $oshaSection)
            ->with('success', 'OSHA safety topic updated.');
    }

    public function destroy(Request $request, OshaSection $oshaSection): RedirectResponse
    {
        abort_unless(OshaSectionAccess::canManage($request->user()), 403);

        $oshaSection->delete();

        return redirect()
            ->route('admin.osha-sections.index')
            ->with('success', 'OSHA safety topic deleted.');
    }

    public function storePresentation(Request $request, OshaSection $oshaSection): RedirectResponse
    {
        $user = $this->viewer($request);
        abort_unless($oshaSection->is_active || OshaSectionAccess::canManage($user), 404);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $note = trim((string) ($validated['note'] ?? ''));

        OshaSectionPresentation::query()->updateOrCreate(
            [
                'osha_section_id' => $oshaSection->id,
                'user_id' => $user->id,
                'presented_on' => today()->toDateString(),
            ],
            [
                'note' => $note === '' ? null : $note,
            ],
        );

        return back()->with('success', 'Marked as presented today.');
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && OshaSectionAccess::canView($user), 403);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Request $request, User $user, bool $creating = false): array
    {
        return OshaSection::validated($request, $creating) + [
            'updated_by' => $user->id,
            ...($creating ? ['created_by' => $user->id] : []),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function categories(): array
    {
        return OshaCategory::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (OshaCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
            ])
            ->all();
    }
}
