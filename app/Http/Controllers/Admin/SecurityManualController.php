<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSecurityIncidentRequest;
use App\Http\Requests\StoreSecurityManualRequest;
use App\Models\SecurityIncidentReport;
use App\Models\SecurityManual;
use App\Models\User;
use App\Services\SecurityManualWorkflow;
use App\Support\SecurityManualAccess;
use App\Support\SecurityManualPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SecurityManualController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->staff($request);
        $this->authorize('viewAny', SecurityManual::class);
        $scope = (string) $request->query('scope', '');
        $allowed = SecurityManualAccess::scopesFor($user);

        $manuals = SecurityManual::query()
            ->with(['acknowledgments' => fn ($query) => $query->where('user_id', $user->id)])
            ->when(! SecurityManualAccess::canManage($user), fn ($query) => $query->where('is_published', true)->whereIn('role_scope', $allowed))
            ->when($scope !== '' && in_array($scope, SecurityManualAccess::SCOPES, true), fn ($query) => $query->where('role_scope', $scope))
            ->orderByDesc('is_published')
            ->orderBy('role_scope')
            ->orderBy('title')
            ->get()
            ->map(fn (SecurityManual $manual): array => SecurityManualPresenter::manual($manual, $user))
            ->values();

        $reports = SecurityIncidentReport::query()
            ->with(['reporter:id,name', 'project:id,name'])
            ->when(! SecurityManualAccess::canManage($user), fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (SecurityIncidentReport $report): array => SecurityManualPresenter::incident($report, SecurityManualAccess::canManage($user)))
            ->values();

        $pending = $manuals->where('is_published', true)->where('acknowledged', false)->count();

        return Inertia::render('Admin/SecurityManual/Index', [
            'manuals' => $manuals,
            'reports' => $reports,
            'scope' => $scope,
            'scopes' => SecurityManualAccess::SCOPES,
            'categories' => SecurityManualAccess::CATEGORIES,
            'urgencies' => SecurityManualAccess::URGENCIES,
            'statuses' => SecurityManualAccess::STATUSES,
            'canManage' => SecurityManualAccess::canManage($user),
            'summary' => [
                'published' => $manuals->where('is_published', true)->count(),
                'pending_acknowledgments' => $pending,
                'open_reports' => $reports->where('status', 'open')->count(),
            ],
        ]);
    }

    public function show(Request $request, SecurityManual $securityManual): Response
    {
        $user = $this->staff($request);
        $this->authorize('view', $securityManual);
        $securityManual->load(['acknowledgments' => fn ($query) => $query->where('user_id', $user->id)]);

        return Inertia::render('Admin/SecurityManual/Show', [
            'manual' => SecurityManualPresenter::manual($securityManual, $user),
            'canManage' => SecurityManualAccess::canManage($user),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->staff($request);
        $this->authorize('create', SecurityManual::class);

        return Inertia::render('Admin/SecurityManual/Form', [
            'manual' => null,
            'scopes' => SecurityManualAccess::SCOPES,
        ]);
    }

    public function store(StoreSecurityManualRequest $request, SecurityManualWorkflow $workflow): RedirectResponse
    {
        $user = $this->staff($request);
        $published = $request->boolean('is_published');
        $manual = SecurityManual::query()->create([
            ...$request->safe()->only(['title', 'version', 'summary', 'content', 'role_scope']),
            'is_published' => $published,
            'published_at' => $published ? now() : null,
            'created_by' => $user->id,
        ]);

        if ($published) {
            $workflow->published($user, $manual, $request);
        }

        return redirect()->route('admin.security-manuals.show', $manual);
    }

    public function edit(Request $request, SecurityManual $securityManual): Response
    {
        $this->staff($request);
        $this->authorize('update', $securityManual);

        return Inertia::render('Admin/SecurityManual/Form', [
            'manual' => SecurityManualPresenter::manual($securityManual, $request->user()),
            'scopes' => SecurityManualAccess::SCOPES,
        ]);
    }

    public function update(StoreSecurityManualRequest $request, SecurityManual $securityManual, SecurityManualWorkflow $workflow): RedirectResponse
    {
        $user = $this->staff($request);
        $wasPublished = $securityManual->is_published;
        $published = $request->boolean('is_published');
        $securityManual->fill([
            ...$request->safe()->only(['title', 'version', 'summary', 'content', 'role_scope']),
            'is_published' => $published,
            'published_at' => $published ? ($securityManual->published_at ?? now()) : null,
        ]);
        $securityManual->save();

        if ($published && ! $wasPublished) {
            $workflow->published($user, $securityManual, $request);
        }

        return redirect()->route('admin.security-manuals.show', $securityManual);
    }

    public function acknowledge(Request $request, SecurityManual $securityManual, SecurityManualWorkflow $workflow): RedirectResponse
    {
        $user = $this->staff($request);
        $this->authorize('acknowledge', $securityManual);
        $workflow->acknowledge($user, $securityManual, $request);

        return back();
    }

    public function storeReport(StoreSecurityIncidentRequest $request, SecurityManualWorkflow $workflow): RedirectResponse
    {
        $workflow->report($this->staff($request), $request->validated(), $request);

        return back();
    }

    public function updateReport(Request $request, SecurityIncidentReport $securityIncidentReport, SecurityManualWorkflow $workflow): RedirectResponse
    {
        $user = $this->staff($request);
        $this->authorize('update', $securityIncidentReport);
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', SecurityManualAccess::STATUSES)],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $workflow->updateReport($user, $securityIncidentReport, $data, $request);

        return back();
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
