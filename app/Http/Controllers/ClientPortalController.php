<?php

namespace App\Http\Controllers;

use App\Models\ClientPaymentTerm;
use App\Models\DailyTaskPhoto;
use App\Models\Project;
use App\Models\ProjectClientInquiry;
use App\Models\ProjectClientPhoto;
use App\Models\ProjectContract;
use App\Models\QualityControlReport;
use App\Models\Quotation;
use App\Models\User;
use App\Services\UserActivityLogger;
use App\Support\ClientPortalAccess;
use App\Support\NdaAccess;
use App\Support\ProjectProgress;
use App\Support\QualityControlAssignments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->client($request);
        abort_unless(ClientPortalAccess::canViewProjects($user), 403);

        $projects = ClientPortalAccess::projects($user)
            ->with('status:id,name,slug')
            ->orderBy('name')
            ->get()
            ->map(function (Project $project) use ($user): array {
                $progress = ProjectProgress::for($project, true);

                return [
                    'uuid' => $project->uuid,
                    ...$this->summary($project),
                    'overall_progress' => ClientPortalAccess::canViewProgress($user) ? $progress['overall_progress'] : null,
                    'is_working_today' => ClientPortalAccess::canViewProgress($user) && $progress['is_working_today'],
                    'photos_count' => ClientPortalAccess::canViewPhotos($user) ? count($progress['photos']) : 0,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Portal/Index', [
            'company' => ClientPortalAccess::company($user)?->name,
            'canManageTeam' => ClientPortalAccess::canManageTeam($user),
            'projects' => $projects,
            'qualityReports' => QualityControlAssignments::assignedTo($user)
                ->map(fn (QualityControlReport $report): array => QualityControlAssignments::reportPayload($report))
                ->all(),
        ]);
    }

    public function show(Request $request, Project $project): Response
    {
        $user = $this->client($request);
        abort_unless(ClientPortalAccess::canViewProject($user, $project), 404);

        $project->load('status:id,name,slug');
        $progress = ClientPortalAccess::canViewProgress($user)
            ? ProjectProgress::for($project, true)
            : [
                'overall_progress' => null,
                'tasks_total' => 0,
                'tasks_done' => 0,
                'is_working_today' => false,
                'schedules' => [],
                'tasks' => [],
                'photos' => [],
                'videos' => [],
            ];

        if (! ClientPortalAccess::canViewPhotos($user)) {
            $progress['photos'] = [];
        }

        if (! ClientPortalAccess::canViewVideos($user)) {
            $progress['videos'] = [];
        }

        return Inertia::render('Portal/Show', [
            'project' => [
                'uuid' => $project->uuid,
                ...$this->summary($project),
                'estimated_start_date' => $project->estimated_start_date?->toDateString(),
                'estimated_end_date' => $project->estimated_end_date?->toDateString(),
                'public_notes' => $project->public_notes,
            ],
            'progress' => $progress,
            'canManageTeam' => ClientPortalAccess::canManageTeam($user),
            'canPay' => $user->usesClientManagerMenu(),
            'canUploadPhotos' => ClientPortalAccess::canUploadPhotos($user),
            'canPostInquiry' => ClientPortalAccess::canPostInquiry($user),
            'canViewQuotations' => ClientPortalAccess::canViewQuotations($user),
            'canApproveQuotations' => ClientPortalAccess::canApproveQuotations($user),
            'inquiries' => ClientPortalAccess::canPostInquiry($user) || ClientPortalAccess::canViewProjects($user)
                ? ProjectClientInquiry::query()
                    ->where('project_id', $project->id)
                    ->with('user:id,name')
                    ->latest('id')
                    ->get()
                    ->map(fn (ProjectClientInquiry $inquiry): array => [
                        'uuid' => $inquiry->uuid,
                        'body' => $inquiry->body,
                        'author' => $inquiry->user?->name,
                        'posted_on' => $inquiry->created_at?->toDateTimeString(),
                    ])
                    ->all()
                : [],
            'quotations' => ClientPortalAccess::canViewQuotations($user)
                ? $this->quotations($user, $project)
                : [],
            'contracts' => $this->contracts($project),
        ]);
    }

    public function photo(Request $request, string $photo): StreamedResponse
    {
        $user = $this->client($request);
        abort_unless(ClientPortalAccess::canViewPhotos($user), 403);

        $jobPhoto = DailyTaskPhoto::query()->where('uuid', $photo)->first();
        $clientPhoto = $jobPhoto ? null : ProjectClientPhoto::query()->where('uuid', $photo)->first();
        $record = $jobPhoto ?? $clientPhoto;
        abort_unless($record, 404);

        $project = $jobPhoto
            ? $jobPhoto->completion?->schedule?->project
            : $clientPhoto?->project;

        abort_unless($project && ClientPortalAccess::canViewProject($user, $project), 404);
        abort_unless(NdaAccess::allows($user, $project), 404);
        abort_if($this->photoHiddenFromClient($record), 404);
        abort_unless(Storage::disk('local')->exists($record->path), 404);
        app(UserActivityLogger::class)->logFileAccess($user, $request, 'preview', $record);

        return Storage::disk('local')->response($record->path, $record->original_name, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function storePhoto(Request $request, Project $project): RedirectResponse
    {
        $user = $this->client($request);
        abort_unless(ClientPortalAccess::canUploadPhotos($user), 403);
        abort_unless(ClientPortalAccess::canViewProject($user, $project), 404);

        $validated = $request->validate([
            'photo' => ['required', 'file', 'image', 'max:8192'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $path = $validated['photo']->store('client-project-photos', 'local');

        ProjectClientPhoto::query()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'path' => $path,
            'original_name' => $validated['photo']->getClientOriginalName(),
            'mime_type' => $validated['photo']->getClientMimeType(),
            'size' => $validated['photo']->getSize() ?: 0,
            'caption' => $validated['caption'] ?? null,
            'client_visible' => true,
            'is_draft' => false,
        ]);

        return back()->with('success', 'Photo uploaded.');
    }

    public function storeInquiry(Request $request, Project $project): RedirectResponse
    {
        $user = $this->client($request);
        abort_unless(ClientPortalAccess::canPostInquiry($user), 403);
        abort_unless(ClientPortalAccess::canViewProject($user, $project), 404);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        ProjectClientInquiry::query()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'body' => $validated['body'],
        ]);

        return back()->with('success', 'Inquiry sent.');
    }

    public function approveQuotation(Request $request, Quotation $quotation): RedirectResponse
    {
        $user = $this->client($request);
        abort_unless(ClientPortalAccess::canApproveQuotations($user), 403);

        $project = $quotation->project;
        abort_unless($project && ClientPortalAccess::canViewProject($user, $project), 404);
        abort_unless(in_array($quotation->status, ['sent'], true), 403);

        $quotation->forceFill(['status' => 'accepted'])->save();

        return back()->with('success', 'Quotation approved.');
    }

    public function qualityReport(Request $request, QualityControlReport $report): Response
    {
        $user = $this->client($request);
        abort_unless((int) $report->assigned_to_user_id === (int) $user->id, 404);

        return Inertia::render('Portal/QualityReport', [
            'report' => QualityControlAssignments::reportPayload($report),
        ]);
    }

    private function client(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && ClientPortalAccess::canOpen($user), 403);

        return $user;
    }

    private function photoHiddenFromClient(DailyTaskPhoto|ProjectClientPhoto $photo): bool
    {
        if (array_key_exists('client_visible', $photo->getAttributes()) && ! $photo->client_visible) {
            return true;
        }

        return array_key_exists('is_draft', $photo->getAttributes()) && (bool) $photo->is_draft;
    }

    /**
     * @return list<array{uuid: string, number: string|null, title: string, status: string, status_label: string, amount: string|null}>
     */
    private function quotations(User $user, Project $project): array
    {
        return Quotation::query()
            ->where('project_id', $project->id)
            ->whereIn('status', ['sent', 'accepted', 'declined', 'expired'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Quotation $quotation): array => [
                'uuid' => $quotation->uuid,
                'number' => $quotation->quotation_number,
                'title' => $quotation->title,
                'status' => $quotation->status,
                'status_label' => Quotation::statusLabel((string) $quotation->status),
                'amount' => $quotation->project_amount !== null ? (string) $quotation->project_amount : null,
            ])
            ->all();
    }

    /**
     * @return list<array{title: string, signed_on: ?string, terms: list<array{label: string, amount: string, due_on: string, status: string, automatic: bool}>}>
     */
    private function contracts(Project $project): array
    {
        return ProjectContract::query()
            ->where('project_id', $project->id)
            ->where('status', 'signed')
            ->with('terms')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ProjectContract $contract): array => [
                'title' => $contract->title,
                'signed_on' => $contract->signed_on?->format('M j, Y'),
                'terms' => $contract->terms->map(fn (ClientPaymentTerm $term): array => [
                    'label' => $term->label,
                    'amount' => number_format((float) $term->amount, 2, '.', ''),
                    'due_on' => $term->due_on?->format('M j, Y') ?? '',
                    'status' => $term->status,
                    'automatic' => (bool) $term->automatic,
                ])->all(),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Project $project): array
    {
        return [
            'project_number' => $project->project_number,
            'name' => $project->name,
            'status' => $project->status?->name,
            'status_slug' => $project->status?->slug,
            'address' => collect([
                $project->site_address_line_1,
                $project->site_city,
                $project->site_state,
            ])->filter()->implode(', ') ?: null,
        ];
    }
}
