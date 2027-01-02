<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InstallationEstimateLine;
use App\Models\InstallationEstimatePackage;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Support\InstallationEstimateCalculator;
use App\Support\InstallationEstimateDocument;
use App\Support\NdaAccess;
use App\Support\ProjectAccess;
use App\Support\QuotationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstallationEstimateController extends Controller
{
    public function index(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeView($request, $project);

        if (ProjectAccess::canUpdate($request->user())) {
            return redirect()->route('admin.projects.edit', [
                'project' => $project,
                'section' => 'installation-estimates',
            ]);
        }

        return redirect()->route('admin.projects.show', [
            'project' => $project,
            'section' => 'installation-estimates',
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeUpdate($request, $project);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(InstallationEstimateCalculator::STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $package = $project->installationEstimatePackages()->create([
            ...$validated,
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.projects.installation-estimates.index', ['project' => $project, 'package' => $package->uuid])
            ->with('success', 'Estimate package created.');
    }

    public function update(Request $request, Project $project, InstallationEstimatePackage $installationEstimatePackage): RedirectResponse
    {
        $this->authorizePackage($request, $project, $installationEstimatePackage, true);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(InstallationEstimateCalculator::STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'contingency_enabled' => ['required', 'boolean'],
            'contingency_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'overhead_enabled' => ['required', 'boolean'],
            'overhead_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $installationEstimatePackage->update([
            ...$validated,
            'contingency_percent' => $validated['contingency_percent'] ?? 0,
            'overhead_percent' => $validated['overhead_percent'] ?? 0,
            'updated_by' => $request->user()?->id,
        ]);

        return back()->with('success', 'Estimate package saved.');
    }

    public function duplicate(Request $request, Project $project, InstallationEstimatePackage $installationEstimatePackage): RedirectResponse
    {
        $this->authorizePackage($request, $project, $installationEstimatePackage, true);
        $installationEstimatePackage->load('lines');

        $copy = DB::transaction(function () use ($request, $project, $installationEstimatePackage): InstallationEstimatePackage {
            $copy = $project->installationEstimatePackages()->create([
                'name' => $installationEstimatePackage->name.' copy',
                'status' => 'draft',
                'notes' => $installationEstimatePackage->notes,
                'contingency_enabled' => $installationEstimatePackage->contingency_enabled,
                'contingency_percent' => $installationEstimatePackage->contingency_percent,
                'overhead_enabled' => $installationEstimatePackage->overhead_enabled,
                'overhead_percent' => $installationEstimatePackage->overhead_percent,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            foreach ($installationEstimatePackage->lines as $line) {
                $copy->lines()->create([
                    'section' => $line->section,
                    'sort_order' => $line->sort_order,
                    'payload' => $line->payload,
                    'subtotal' => $line->subtotal,
                ]);
            }

            return $copy;
        });

        return redirect()
            ->route('admin.projects.installation-estimates.index', ['project' => $project, 'package' => $copy->uuid])
            ->with('success', 'Estimate package duplicated.');
    }

    public function destroy(Request $request, Project $project, InstallationEstimatePackage $installationEstimatePackage): RedirectResponse
    {
        $this->authorizePackage($request, $project, $installationEstimatePackage, true);
        $installationEstimatePackage->delete();

        return redirect()
            ->route('admin.projects.installation-estimates.index', $project)
            ->with('success', 'Estimate package deleted.');
    }

    public function storeLine(Request $request, Project $project, InstallationEstimatePackage $installationEstimatePackage): RedirectResponse
    {
        $this->authorizePackage($request, $project, $installationEstimatePackage, true);

        $validated = $this->validatedLine($request);
        $installationEstimatePackage->lines()->create([
            'section' => $validated['section'],
            'sort_order' => ((int) $installationEstimatePackage->lines()->max('sort_order')) + 1,
            'payload' => $validated['payload'],
            'subtotal' => InstallationEstimateCalculator::lineSubtotal($validated['section'], $validated['payload']),
        ]);

        return back()->with('success', 'Line item added.');
    }

    public function updateLine(Request $request, Project $project, InstallationEstimatePackage $installationEstimatePackage, InstallationEstimateLine $installationEstimateLine): RedirectResponse
    {
        $this->authorizePackage($request, $project, $installationEstimatePackage, true);
        abort_unless($installationEstimateLine->installation_estimate_package_id === $installationEstimatePackage->id, 404);

        $validated = $this->validatedLine($request);
        $installationEstimateLine->update([
            'section' => $validated['section'],
            'payload' => $validated['payload'],
            'subtotal' => InstallationEstimateCalculator::lineSubtotal($validated['section'], $validated['payload']),
        ]);

        return back()->with('success', 'Line item saved.');
    }

    public function destroyLine(Request $request, Project $project, InstallationEstimatePackage $installationEstimatePackage, InstallationEstimateLine $installationEstimateLine): RedirectResponse
    {
        $this->authorizePackage($request, $project, $installationEstimatePackage, true);
        abort_unless($installationEstimateLine->installation_estimate_package_id === $installationEstimatePackage->id, 404);
        $installationEstimateLine->delete();

        return back()->with('success', 'Line item deleted.');
    }

    public function exportCsv(Request $request, Project $project, ?InstallationEstimatePackage $installationEstimatePackage = null): StreamedResponse
    {
        $this->authorizeView($request, $project);
        if ($installationEstimatePackage) {
            abort_unless($installationEstimatePackage->project_id === $project->id, 404);
        }

        return (new InstallationEstimateDocument($project, $installationEstimatePackage, $request->user()))->csvResponse();
    }

    public function exportPdf(Request $request, Project $project, ?InstallationEstimatePackage $installationEstimatePackage = null): Response
    {
        $this->authorizeView($request, $project);
        if ($installationEstimatePackage) {
            abort_unless($installationEstimatePackage->project_id === $project->id, 404);
        }

        return (new InstallationEstimateDocument($project, $installationEstimatePackage, $request->user()))->pdfResponse();
    }

    public function print(Request $request, Project $project, ?InstallationEstimatePackage $installationEstimatePackage = null): Response
    {
        $this->authorizeView($request, $project);
        if ($installationEstimatePackage) {
            abort_unless($installationEstimatePackage->project_id === $project->id, 404);
        }

        return (new InstallationEstimateDocument($project, $installationEstimatePackage, $request->user()))->printResponse();
    }

    public function pushQuotation(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeUpdate($request, $project);
        abort_unless(QuotationAccess::canCreate($request->user()), 403);

        $packages = $project->installationEstimatePackages()->with('lines')->get();

        if ($packages->isEmpty()) {
            return back()->with('error', 'Add an estimate package before pushing totals.');
        }

        $contractorId = $project->contractors()->value('contractors.id');

        if (! $contractorId) {
            return back()->with('error', 'Add a contractor to this project before creating a quotation draft.');
        }

        $quotation = DB::transaction(function () use ($request, $project, $packages, $contractorId): Quotation {
            $quotation = $project->quotations()->where('status', 'draft')->latest('id')->first();

            if (! $quotation) {
                $quotation = Quotation::create([
                    'contractor_id' => $contractorId,
                    'project_id' => $project->id,
                    'title' => $project->name.' installation estimate',
                    'status' => 'draft',
                    'created_by' => $request->user()?->id,
                ]);
            }

            $quotation->lineItems()
                ->where('description', 'like', 'Installation estimate:%')
                ->delete();

            $sort = ((int) $quotation->lineItems()->max('sort_order')) + 1;

            foreach ($packages as $package) {
                $totals = InstallationEstimateCalculator::packageTotals($package);
                QuotationLineItem::create([
                    'quotation_id' => $quotation->id,
                    'description' => 'Installation estimate: '.$package->name,
                    'quantity' => 1,
                    'unit_price' => $totals['grand'],
                    'extended' => $totals['grand'],
                    'sort_order' => $sort++,
                ]);
            }

            $quotation->forceFill([
                'project_amount' => $packages->sum(fn (InstallationEstimatePackage $package): float => InstallationEstimateCalculator::packageTotals($package)['grand']),
            ])->save();

            return $quotation;
        });

        return redirect()
            ->route('admin.quotations.show', $quotation)
            ->with('success', 'Installation estimate totals were added to the quotation draft.');
    }

    /**
     * @return array{section: string, payload: array<string, mixed>}
     */
    private function validatedLine(Request $request): array
    {
        $validated = $request->validate([
            'section' => ['required', Rule::in(InstallationEstimateCalculator::SECTIONS)],
            'payload' => ['required', 'array'],
        ]);

        $payload = $validated['payload'];
        $section = $validated['section'];

        $rules = match ($section) {
            'labor' => [
                'role' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'hours' => ['required', 'numeric', 'min:0'],
                'hourly_rate' => ['required', 'numeric', 'min:0'],
                'burden_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            ],
            'equipment' => [
                'item' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'duration' => ['required', 'numeric', 'min:0'],
                'duration_unit' => ['nullable', Rule::in(['days', 'hours'])],
                'rate' => ['required', 'numeric', 'min:0'],
                'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            ],
            'opening_prep' => [
                'opening_tag' => ['required', 'string', 'max:255'],
                'prep_task' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'unit_cost' => ['nullable', 'numeric', 'min:0'],
                'labor_hours' => ['nullable', 'numeric', 'min:0'],
                'labor_rate' => ['nullable', 'numeric', 'min:0'],
                'material_cost' => ['nullable', 'numeric', 'min:0'],
            ],
            default => [
                'opening_tag' => ['nullable', 'string', 'max:255'],
                'hardware_set' => ['nullable', 'string', 'max:255'],
                'description' => ['required', 'string', 'max:255'],
                'qty' => ['required', 'numeric', 'min:0'],
                'time_per_unit' => ['required', 'numeric', 'min:0'],
                'time_unit' => ['nullable', Rule::in(['minutes', 'hours'])],
                'labor_rate' => ['required', 'numeric', 'min:0'],
            ],
        };

        $payload = validator($payload, $rules)->validate();

        return [
            'section' => $section,
            'payload' => $payload,
        ];
    }

    private function authorizeView(Request $request, Project $project): void
    {
        abort_unless(ProjectAccess::canView($request->user()), 403);
        abort_unless(ProjectAccess::canOpen($request->user(), $project), 403);
        NdaAccess::logView($request->user(), $request, $project);
    }

    private function authorizeUpdate(Request $request, Project $project): void
    {
        $this->authorizeView($request, $project);
        abort_unless(ProjectAccess::canUpdate($request->user()), 403);
    }

    private function authorizePackage(Request $request, Project $project, InstallationEstimatePackage $package, bool $update = false): void
    {
        $update ? $this->authorizeUpdate($request, $project) : $this->authorizeView($request, $project);
        abort_unless($package->project_id === $project->id, 404);
    }
}
