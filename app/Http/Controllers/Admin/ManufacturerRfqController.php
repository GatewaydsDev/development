<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesTakeoffs;
use App\Http\Controllers\Controller;
use App\Models\Contractor;
use App\Models\Quotation;
use App\Models\Takeoff;
use App\Models\TakeoffExtractedItem;
use App\Models\TakeoffRfqLine;
use App\Models\TakeoffRfqPackage;
use App\Services\Documents\ManufacturerRfq;
use App\Support\ManufacturerRfqDocument;
use App\Support\QuotationAccess;
use App\Support\TakeoffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ManufacturerRfqController extends Controller
{
    use AuthorizesTakeoffs;

    public function show(Request $request, Takeoff $takeoff): InertiaResponse
    {
        $user = $this->takeoffUser($request);
        abort_unless(TakeoffAccess::canView($user), 403);
        $takeoff->load(['project.contractors', 'rfqPackages.lines']);
        $contractors = $takeoff->project?->contractors ?? collect();

        if ($contractors->isEmpty()) {
            $contractors = Contractor::query()->orderBy('name')->limit(200)->get(['id', 'name']);
        }

        return Inertia::render('Admin/Takeoffs/Rfq', [
            'takeoffUuid' => $takeoff->uuid,
            'projectName' => $takeoff->project?->name ?: $takeoff->title,
            'canEdit' => TakeoffAccess::canUpdate($user) && $takeoff->status !== 'archived',
            'canQuote' => QuotationAccess::canCreate($user),
            'verifiedCount' => TakeoffExtractedItem::query()
                ->where('takeoff_id', $takeoff->id)
                ->where('verification_status', 'verified')
                ->count(),
            'contractors' => $contractors->map(fn (Contractor $contractor): array => [
                'id' => $contractor->id,
                'name' => $contractor->name,
            ])->values()->all(),
            'packages' => $takeoff->rfqPackages->map(fn (TakeoffRfqPackage $package): array => [
                'id' => $package->id,
                'uuid' => $package->uuid,
                'title' => $package->title,
                'package_key' => $package->package_key,
                'notes' => $package->notes,
                'questions' => $package->questions ?? [],
                'lines' => $package->lines->map(fn (TakeoffRfqLine $line): array => [
                    'id' => $line->id,
                    'uuid' => $line->uuid,
                    'door_numbers' => $line->door_numbers ?? [],
                    'asset_ids' => $line->asset_ids ?? [],
                    'quantity' => $line->quantity,
                    'leaf_quantity' => $line->leaf_quantity,
                    'dimensions' => $line->dimensions,
                    'material' => $line->material,
                    'thickness' => $line->thickness,
                    'fire_rating' => $line->fire_rating,
                    'hardware' => $line->hardware,
                    'frame' => $line->frame,
                    'door_type' => $line->door_type,
                    'specialty' => $line->specialty,
                    'drawing_references' => $line->drawing_references,
                    'specification_references' => $line->specification_references,
                    'questions' => $line->questions ?? [],
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, Takeoff $takeoff, ManufacturerRfq $rfq): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        $count = $rfq->store($takeoff, $user);

        return response()->json(['packages' => $count]);
    }

    public function updatePackage(Request $request, Takeoff $takeoff, TakeoffRfqPackage $package): JsonResponse
    {
        $this->ensureEditable($request, $takeoff);
        abort_unless((int) $package->takeoff_id === (int) $takeoff->id, 404);
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
            'questions' => ['nullable', 'string', 'max:10000'],
        ]);
        $questions = collect(preg_split('/\r\n|\r|\n/', (string) ($data['questions'] ?? '')) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values()
            ->all();
        $package->update([
            'notes' => $data['notes'] ?? null,
            'questions' => $questions,
        ]);

        return response()->json(['id' => $package->id]);
    }

    public function updateLine(Request $request, Takeoff $takeoff, TakeoffRfqLine $line): JsonResponse
    {
        $this->ensureEditable($request, $takeoff);
        abort_unless((int) $line->takeoff_id === (int) $takeoff->id, 404);
        $data = $request->validate([
            'door_numbers' => ['nullable', 'string', 'max:2000'],
            'asset_ids' => ['nullable', 'string', 'max:2000'],
            'quantity' => ['nullable', 'integer', 'min:0'],
            'leaf_quantity' => ['nullable', 'integer', 'min:0'],
            'dimensions' => ['nullable', 'string', 'max:2000'],
            'material' => ['nullable', 'string', 'max:255'],
            'thickness' => ['nullable', 'string', 'max:255'],
            'fire_rating' => ['nullable', 'string', 'max:255'],
            'hardware' => ['nullable', 'string', 'max:255'],
            'frame' => ['nullable', 'string', 'max:255'],
            'door_type' => ['nullable', 'string', 'max:255'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'drawing_references' => ['nullable', 'string', 'max:2000'],
            'specification_references' => ['nullable', 'string', 'max:2000'],
            'questions' => ['nullable', 'string', 'max:5000'],
        ]);
        $fill = collect($data)->only([
            'quantity', 'leaf_quantity', 'dimensions', 'material', 'thickness', 'fire_rating',
            'hardware', 'frame', 'door_type', 'specialty', 'drawing_references', 'specification_references',
        ])->all();

        if (array_key_exists('door_numbers', $data)) {
            $fill['door_numbers'] = $this->list((string) ($data['door_numbers'] ?? ''));
        }

        if (array_key_exists('asset_ids', $data)) {
            $fill['asset_ids'] = $this->list((string) ($data['asset_ids'] ?? ''));
        }

        if (array_key_exists('questions', $data)) {
            $fill['questions'] = $this->list((string) ($data['questions'] ?? ''), "\n");
        }

        $line->update($fill);

        return response()->json(['id' => $line->id]);
    }

    public function pdf(Request $request, Takeoff $takeoff, TakeoffRfqPackage $package): Response
    {
        abort_unless(TakeoffAccess::canView($this->takeoffUser($request)), 403);
        abort_unless((int) $package->takeoff_id === (int) $takeoff->id, 404);

        return (new ManufacturerRfqDocument($package, $request->user()))->pdfResponse();
    }

    public function quotation(Request $request, Takeoff $takeoff, TakeoffRfqPackage $package): RedirectResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        abort_unless(QuotationAccess::canCreate($user), 403);
        abort_unless((int) $package->takeoff_id === (int) $takeoff->id, 404);
        $package->load('lines');
        $data = $request->validate([
            'contractor_id' => ['required', 'integer', 'exists:contractors,id'],
        ]);
        $quotation = Quotation::query()->create([
            'contractor_id' => $data['contractor_id'],
            'project_id' => $takeoff->project_id,
            'title' => 'RFQ — '.$package->title,
            'status' => 'draft',
            'notes' => trim($package->title."\n\n".implode("\n", $package->questions ?? []).($package->notes ? "\n\n".$package->notes : '')),
            'created_by' => $user->id,
        ]);

        foreach ($package->lines as $index => $line) {
            $description = trim(implode(' ', array_filter([
                implode(', ', $line->door_numbers ?? []),
                $line->door_type,
                $line->material,
                $line->frame ? 'Frame '.$line->frame : null,
                $line->hardware ? 'Hardware '.$line->hardware : null,
                $line->fire_rating ? 'Fire '.$line->fire_rating : null,
                $line->specification_references ? 'Spec '.$line->specification_references : null,
            ])));
            $quotation->lineItems()->create([
                'description' => $description !== '' ? $description : 'Verified openings',
                'quantity' => $line->leaf_quantity ?: $line->quantity,
                'size' => $line->dimensions,
                'unit_price' => 0,
                'extended' => 0,
                'sort_order' => $index + 1,
            ]);
        }

        $takeoff->record($user, 'rfq.quotation', 'Opened '.$package->title.' in quotation '.$quotation->quotation_number.'.');

        return redirect()
            ->route('admin.quotations.edit', $quotation)
            ->with('success', 'The RFQ was opened in a draft quotation. The quotation layout is ready for review.');
    }

    /**
     * @return list<string>
     */
    private function list(string $value, string $separator = ','): array
    {
        return collect(preg_split('/'.preg_quote($separator, '/').'/', $value) ?: [])
            ->map(fn (string $part): string => trim($part))
            ->filter()
            ->values()
            ->all();
    }
}
