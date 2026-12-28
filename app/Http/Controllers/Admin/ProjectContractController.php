<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientPaymentTerm;
use App\Models\Project;
use App\Models\ProjectContract;
use App\Support\ProjectContractViews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectContractController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('Admin/Contracts/Index', [
            'filters' => ['search' => $search],
            'contracts' => $this->listing($search),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Contracts/Form', [
            'contract' => null,
            'projects' => $this->projects(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $project = $this->project($data['project_id']);

        $contract = DB::transaction(function () use ($request, $data, $project): ProjectContract {
            $contract = ProjectContract::query()->create([
                'project_id' => $project->id,
                'user_id' => $request->user()?->id,
                'title' => trim($data['title']),
                'status' => $data['status'],
                'signed_on' => $this->signedOn($data),
                'notes' => $this->notes($data['notes'] ?? null),
            ]);
            $this->syncTerms($contract, $data['terms'], (int) $project->client_company_id, (int) $request->user()?->id);

            return $contract;
        });

        return redirect()
            ->route('admin.contracts.show', $contract)
            ->with('success', 'Contract saved.');
    }

    public function show(ProjectContract $contract): Response
    {
        $this->authorize('view', $contract);
        $contract->load(['project:id,uuid,name,project_number,client_company_id', 'project.clientCompany:id,name', 'terms']);

        return Inertia::render('Admin/Contracts/Show', [
            'contract' => $this->payload($contract),
        ]);
    }

    public function edit(ProjectContract $contract): Response
    {
        $this->authorize('view', $contract);
        $contract->load('terms');

        return Inertia::render('Admin/Contracts/Form', [
            'contract' => $this->payload($contract),
            'projects' => $this->projects(),
        ]);
    }

    public function update(Request $request, ProjectContract $contract): RedirectResponse
    {
        $data = $this->validated($request);
        $project = $this->project($data['project_id']);

        DB::transaction(function () use ($request, $contract, $data, $project): void {
            $contract->update([
                'project_id' => $project->id,
                'title' => trim($data['title']),
                'status' => $data['status'],
                'signed_on' => $this->signedOn($data),
                'notes' => $this->notes($data['notes'] ?? null),
            ]);
            $this->syncTerms($contract, $data['terms'], (int) $project->client_company_id, (int) $request->user()?->id);
        });

        return redirect()
            ->route('admin.contracts.show', $contract)
            ->with('success', 'Contract updated.');
    }

    public function destroy(ProjectContract $contract): RedirectResponse
    {
        if ($contract->terms()->where('status', 'paid')->exists()) {
            throw ValidationException::withMessages([
                'contract' => 'This contract has a paid term, so it stays on file.',
            ]);
        }

        $contract->delete();

        return redirect()
            ->route('admin.contracts.index')
            ->with('success', 'Contract removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(ProjectContract::STATUSES))],
            'signed_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'terms' => ['required', 'array', 'min:1', 'max:24'],
            'terms.*.uuid' => ['nullable', 'uuid'],
            'terms.*.label' => ['required', 'string', 'max:255'],
            'terms.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'terms.*.due_on' => ['required', 'date'],
            'terms.*.automatic' => ['required', 'boolean'],
        ]);
    }

    private function project(int $id): Project
    {
        $project = Project::query()->findOrFail($id);

        if (! $project->client_company_id) {
            throw ValidationException::withMessages([
                'project_id' => 'Choose a project that belongs to a client company.',
            ]);
        }

        return $project;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function signedOn(array $data): ?string
    {
        if ($data['status'] !== 'signed') {
            return $data['signed_on'] ?: null;
        }

        return $data['signed_on'] ?: now()->toDateString();
    }

    private function notes(?string $notes): ?string
    {
        $notes = trim((string) $notes);

        return $notes === '' ? null : $notes;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function syncTerms(ProjectContract $contract, array $rows, int $companyId, int $userId): void
    {
        $existing = $contract->terms()->get()->keyBy('uuid');
        $kept = [];

        foreach ($rows as $row) {
            $term = filled($row['uuid'] ?? null) ? $existing->get($row['uuid']) : null;
            $locked = $term && ! in_array($term->status, ['scheduled', 'failed'], true);

            if ($locked) {
                $kept[] = $term->id;

                continue;
            }

            $payload = [
                'client_company_id' => $companyId,
                'project_contract_id' => $contract->id,
                'user_id' => $term?->user_id ?? $userId,
                'label' => trim((string) $row['label']),
                'amount' => number_format((float) $row['amount'], 2, '.', ''),
                'due_on' => $row['due_on'],
                'automatic' => (bool) $row['automatic'],
                'status' => $term->status ?? 'scheduled',
            ];

            if ($term) {
                $term->update($payload);
                $kept[] = $term->id;
            } else {
                $kept[] = $contract->terms()->create($payload)->id;
            }
        }

        $missingPaid = $existing->contains(
            fn (ClientPaymentTerm $term): bool => ! in_array($term->status, ['scheduled', 'failed'], true)
                && ! in_array($term->id, $kept, true),
        );

        if ($missingPaid) {
            throw ValidationException::withMessages([
                'terms' => 'A paid term has to stay on the contract.',
            ]);
        }

        $contract->terms()->whereNotIn('id', $kept)->whereIn('status', ['scheduled', 'failed'])->delete();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function projects(): array
    {
        return Project::query()
            ->whereNotNull('client_company_id')
            ->orderBy('name')
            ->get(['id', 'name', 'project_number'])
            ->map(fn (Project $project): array => [
                'value' => (string) $project->id,
                'label' => trim(($project->project_number ? $project->project_number.' · ' : '').$project->name),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ProjectContract $contract): array
    {
        return [
            'uuid' => $contract->uuid,
            'project_id' => (string) $contract->project_id,
            'title' => $contract->title,
            'status' => $contract->status,
            'status_label' => ProjectContract::STATUSES[$contract->status] ?? $contract->status,
            'signed_on' => $contract->signed_on?->toDateString() ?? '',
            'signed_on_label' => $contract->signed_on?->format('M j, Y'),
            'notes' => $contract->notes ?? '',
            'project_name' => $contract->project?->name,
            'project_number' => $contract->project?->project_number,
            'company' => $contract->project?->clientCompany?->name,
            'terms' => $contract->terms->map(fn (ClientPaymentTerm $term): array => [
                'uuid' => $term->uuid,
                'label' => $term->label,
                'amount' => number_format((float) $term->amount, 2, '.', ''),
                'due_on' => $term->due_on?->toDateString() ?? '',
                'due_on_label' => $term->due_on?->format('M j, Y') ?? '',
                'automatic' => (bool) $term->automatic,
                'status' => $term->status,
                'message' => $term->message,
            ])->all(),
        ];
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, mixed>
     */
    private function listing(string $search)
    {
        if (ProjectContractViews::available()) {
            $query = DB::table('project_contract_listing');

            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('title', 'like', $like)
                        ->orWhere('project_name', 'like', $like)
                        ->orWhere('project_number', 'like', $like)
                        ->orWhere('company_name', 'like', $like);
                });
            }

            return $query->orderByDesc('id')->paginate(15)->withQueryString()->through(fn (object $row): array => [
                'uuid' => $row->uuid,
                'title' => $row->title,
                'status' => $row->status,
                'status_label' => ProjectContract::STATUSES[$row->status] ?? $row->status,
                'signed_on' => $row->signed_on,
                'project_name' => $row->project_name,
                'project_number' => $row->project_number,
                'company' => $row->company_name,
                'term_count' => (int) $row->term_count,
                'term_total' => number_format((float) $row->term_total, 2, '.', ''),
            ]);
        }

        return ProjectContract::query()
            ->with(['project:id,name,project_number,client_company_id', 'project.clientCompany:id,name'])
            ->withCount('terms')
            ->withSum('terms', 'amount')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('title', 'like', '%'.$search.'%')
                        ->orWhereHas('project', function ($project) use ($search): void {
                            $project->where('name', 'like', '%'.$search.'%')
                                ->orWhere('project_number', 'like', '%'.$search.'%');
                        });
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ProjectContract $contract): array => [
                'uuid' => $contract->uuid,
                'title' => $contract->title,
                'status' => $contract->status,
                'status_label' => ProjectContract::STATUSES[$contract->status] ?? $contract->status,
                'signed_on' => $contract->signed_on?->toDateString(),
                'project_name' => $contract->project?->name,
                'project_number' => $contract->project?->project_number,
                'company' => $contract->project?->clientCompany?->name,
                'term_count' => (int) $contract->terms_count,
                'term_total' => number_format((float) $contract->terms_sum_amount, 2, '.', ''),
            ]);
    }
}
