<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OshaSection;
use App\Models\OshaSectionPresentation;
use App\Models\User;
use App\Support\OshaSectionAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OshaSectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $canManage = OshaSectionAccess::canManage($user);
        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $installation = trim((string) $request->query('installation', ''));
        $status = (string) $request->query('status', 'active');
        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        if (! $canManage || ! in_array($status, ['active', 'inactive', 'all'], true)) {
            $status = 'active';
        }

        $sections = OshaSection::query()
            ->with('category:id,name')
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($category !== '', function ($query) use ($category): void {
                if (ctype_digit($category)) {
                    $query->where('osha_category_id', (int) $category);

                    return;
                }

                $query->whereHas('category', fn ($query) => $query->where('name', $category));
            })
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
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => collect($sections->items())
                ->map(fn (OshaSection $section): array => $section->toPayload())
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $sections->currentPage(),
                'from' => $sections->firstItem(),
                'last_page' => $sections->lastPage(),
                'per_page' => $sections->perPage(),
                'to' => $sections->lastItem(),
                'total' => $sections->total(),
            ],
            'can' => [
                'view' => true,
                'manage' => $canManage,
            ],
        ]);
    }

    public function show(Request $request, OshaSection $oshaSection): JsonResponse
    {
        $user = $this->viewer($request);
        abort_unless($oshaSection->is_active || OshaSectionAccess::canManage($user), 404);

        $oshaSection->load(['category:id,name', 'creator:id,name', 'updater:id,name']);

        return response()->json([
            'data' => $oshaSection->toPayload(full: true),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->manager($request);
        $section = OshaSection::create(OshaSection::validated($request, creating: true) + [
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return response()->json([
            'data' => $section->toPayload(full: true),
        ], 201);
    }

    public function update(Request $request, OshaSection $oshaSection): JsonResponse
    {
        $user = $this->manager($request);
        $request->merge([
            'title' => $request->exists('title') ? $request->input('title') : $oshaSection->title,
            'osha_code' => $request->exists('osha_code') ? $request->input('osha_code') : $oshaSection->osha_code,
            'osha_category_id' => $request->exists('osha_category_id')
                ? $request->input('osha_category_id')
                : ($request->exists('category') ? null : $oshaSection->osha_category_id),
            'category' => $request->exists('category') ? $request->input('category') : null,
            'installation_types' => $request->exists('installation_types')
                ? $request->input('installation_types')
                : $oshaSection->installation_types,
            'content' => $request->exists('content') ? $request->input('content') : $oshaSection->content,
            'key_takeaways' => $request->exists('key_takeaways') ? $request->input('key_takeaways') : $oshaSection->key_takeaways,
            'is_active' => $request->exists('is_active') ? $request->boolean('is_active') : $oshaSection->is_active,
        ]);
        $oshaSection->update(OshaSection::validated($request) + [
            'updated_by' => $user->id,
        ]);

        return response()->json([
            'data' => $oshaSection->fresh()->toPayload(full: true),
        ]);
    }

    public function destroy(Request $request, OshaSection $oshaSection): JsonResponse
    {
        $this->manager($request);
        $oshaSection->delete();

        return response()->json([
            'deleted' => true,
        ]);
    }

    public function storePresentation(Request $request, OshaSection $oshaSection): JsonResponse
    {
        $user = $this->viewer($request);
        abort_unless($oshaSection->is_active || OshaSectionAccess::canManage($user), 404);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $note = trim((string) ($validated['note'] ?? ''));

        $presentation = OshaSectionPresentation::query()->updateOrCreate(
            [
                'osha_section_id' => $oshaSection->id,
                'user_id' => $user->id,
                'presented_on' => today()->toDateString(),
            ],
            [
                'note' => $note === '' ? null : $note,
            ],
        );

        return response()->json([
            'data' => [
                'uuid' => $presentation->uuid,
                'presented_on' => $presentation->presented_on?->toDateString(),
                'note' => $presentation->note,
                'section_uuid' => $oshaSection->uuid,
            ],
        ], $presentation->wasRecentlyCreated ? 201 : 200);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && OshaSectionAccess::canView($user), 403);

        return $user;
    }

    private function manager(Request $request): User
    {
        $user = $this->viewer($request);
        abort_unless(OshaSectionAccess::canManage($user), 403);

        return $user;
    }
}
