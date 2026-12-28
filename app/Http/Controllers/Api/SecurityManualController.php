<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSecurityIncidentRequest;
use App\Models\SecurityIncidentReport;
use App\Models\SecurityManual;
use App\Models\User;
use App\Services\SecurityManualWorkflow;
use App\Support\SecurityManualAccess;
use App\Support\SecurityManualPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SecurityManualController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $this->authorize('viewAny', SecurityManual::class);

        $manuals = SecurityManual::query()
            ->with(['acknowledgments' => fn ($query) => $query->where('user_id', $user->id)])
            ->where('is_published', true)
            ->whereIn('role_scope', SecurityManualAccess::scopesFor($user))
            ->orderBy('role_scope')
            ->orderBy('title')
            ->get()
            ->map(fn (SecurityManual $manual): array => SecurityManualPresenter::manual($manual, $user))
            ->values();

        return response()->json([
            'manuals' => $manuals,
            'checklist' => [
                'Suspicious link or login: stop and do not enter a password.',
                'Payment change request: call a known phone number on file before changing anything.',
                'Lost phone, tablet, or laptop: report it the same day.',
                'Ransomware or a lock screen pop-up: disconnect if you can, then call a manager. Do not pay the pop-up.',
            ],
            'can_manage' => SecurityManualAccess::canManage($user),
        ]);
    }

    public function show(Request $request, SecurityManual $securityManual): JsonResponse
    {
        $user = $this->staff($request);
        $this->authorize('view', $securityManual);
        $securityManual->load(['acknowledgments' => fn ($query) => $query->where('user_id', $user->id)]);

        return response()->json(['manual' => SecurityManualPresenter::manual($securityManual, $user)]);
    }

    public function acknowledge(Request $request, SecurityManual $securityManual, SecurityManualWorkflow $workflow): JsonResponse
    {
        $user = $this->staff($request);
        $this->authorize('acknowledge', $securityManual);
        $acknowledgment = $workflow->acknowledge($user, $securityManual, $request);

        return response()->json([
            'acknowledged' => true,
            'acknowledged_at' => $acknowledgment->acknowledged_at?->toIso8601String(),
        ]);
    }

    public function storeReport(StoreSecurityIncidentRequest $request, SecurityManualWorkflow $workflow): JsonResponse
    {
        $report = $workflow->report($this->staff($request), $request->validated(), $request);
        $report->load(['reporter:id,name', 'project:id,name']);

        return response()->json([
            'report' => SecurityManualPresenter::incident($report, false),
        ], 201);
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
