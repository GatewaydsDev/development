<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesTakeoffs;
use App\Http\Controllers\Controller;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffDocument;
use App\Models\TakeoffExtractedItem;
use App\Services\Documents\ApprovedOpeningImporter;
use App\Services\Documents\ConstructionAnalysis;
use App\Services\Documents\DoorScheduleInventory;
use App\Services\Documents\DuplicateDoorCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ConstructionAnalysisController extends Controller
{
    use AuthorizesTakeoffs;

    public function addOpenings(Request $request, Takeoff $takeoff, ApprovedOpeningImporter $importer): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);

        return response()->json($importer->add($takeoff, $user));
    }

    public function store(Request $request, Takeoff $takeoff, TakeoffDocument $document, ConstructionAnalysis $analysis): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        abort_unless((int) $document->takeoff_id === (int) $takeoff->id, 404);
        $run = $analysis->start($takeoff, $document, $user);
        $created = $run->wasRecentlyCreated;
        $run->refresh();

        if ($created) {
            $takeoff->record($user, 'document.analyzed', 'Queued document intelligence for '.$document->original_filename.'.');
        }

        return response()->json($this->payload($run));
    }

    public function show(Request $request, Takeoff $takeoff, TakeoffDocument $document): JsonResponse
    {
        abort_unless(\App\Support\TakeoffAccess::canView($this->takeoffUser($request)), 403);
        abort_unless((int) $document->takeoff_id === (int) $takeoff->id, 404);
        $run = TakeoffAnalysisRun::query()
            ->where('takeoff_document_id', $document->id)
            ->latest('id')
            ->first();

        if ($run) {
            $analysis = app(ConstructionAnalysis::class);
            $run = $analysis->releaseStale($run);
            $run = $analysis->step($run);
        }

        return response()->json($run ? $this->payload($run) : ['run' => null, 'pages' => [], 'items' => [], 'summary' => null]);
    }

    public function update(Request $request, Takeoff $takeoff, TakeoffExtractedItem $item, DoorScheduleInventory $inventory, DuplicateDoorCounter $duplicates): JsonResponse
    {
        $this->ensureEditable($request, $takeoff);
        abort_unless((int) $item->takeoff_id === (int) $takeoff->id, 404);
        $data = $request->validate([
            'door_number' => ['nullable', 'string', 'max:255'],
            'asset_id' => ['nullable', 'string', 'max:255'],
            'door_type' => ['nullable', 'string', 'max:255'],
            'frame_type' => ['nullable', 'string', 'max:255'],
            'frame_material' => ['nullable', 'string', 'max:255'],
            'frame_profile' => ['nullable', 'string', 'max:255'],
            'door_material' => ['nullable', 'string', 'max:255'],
            'opening_width' => ['nullable', 'string', 'max:255'],
            'active_leaf_width' => ['nullable', 'string', 'max:255'],
            'inactive_leaf_width' => ['nullable', 'string', 'max:255'],
            'height' => ['nullable', 'string', 'max:255'],
            'thickness' => ['nullable', 'string', 'max:255'],
            'fire_rating' => ['nullable', 'string', 'max:255'],
            'head_detail' => ['nullable', 'string', 'max:255'],
            'jamb_detail' => ['nullable', 'string', 'max:255'],
            'hardware_set' => ['nullable', 'string', 'max:255'],
            'threshold' => ['nullable', 'string', 'max:255'],
            'specification_section' => ['nullable', 'string', 'max:255'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'comments' => ['nullable', 'string', 'max:2000'],
            'assembly' => ['nullable', Rule::in(['single', 'double', 'coiling', 'unknown'])],
        ]);
        $origins = $item->field_origins ?? [];

        foreach ($data as $field => $value) {
            $origins[$field] = 'verified';
        }

        $classified = $inventory->classify([
            ...$item->only([
                'door_number', 'asset_id', 'door_type', 'frame_type', 'material', 'door_material', 'frame_material', 'frame_profile',
                'width', 'opening_width', 'height', 'thickness', 'active_leaf', 'inactive_leaf', 'active_leaf_width', 'inactive_leaf_width',
                'fire_rating', 'head_detail', 'jamb_detail', 'hardware_set', 'threshold', 'specification_section', 'manufacturer', 'comments',
            ]),
            ...$data,
            'width' => $data['opening_width'] ?? $item->width,
            'specialty' => $item->specialty ?? [],
            'source_text' => $item->source_text,
            'field_origins' => $origins,
            'verification_status' => 'verified',
        ], $data['assembly'] ?? null);
        unset($classified['countable']);
        $item->fill($classified);
        $item->save();
        $tags = array_merge(
            $takeoff->openings()->pluck('tag')->filter()->all(),
            TakeoffExtractedItem::query()
                ->where('takeoff_id', $takeoff->id)
                ->where('takeoff_document_id', '!=', $item->takeoff_document_id)
                ->where('counted', true)
                ->pluck('door_number')
                ->filter()
                ->all(),
        );
        $duplicates->apply($item->analysis_run_id, $tags);

        return response()->json($this->payload($item->run()->firstOrFail()));
    }

    public function save(Request $request, Takeoff $takeoff, TakeoffDocument $document, DoorScheduleInventory $inventory): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        abort_unless((int) $document->takeoff_id === (int) $takeoff->id, 404);
        $run = TakeoffAnalysisRun::query()
            ->where('takeoff_document_id', $document->id)
            ->where('status', 'completed')
            ->latest('id')
            ->firstOrFail();
        $summary = $inventory->summarize($this->summaryItems($run));
        $run->forceFill([
            'summary' => $summary,
            'verified_at' => now(),
            'verified_by' => $user->id,
        ])->save();
        $takeoff->record($user, 'document.inventory_saved', 'Saved the verified door schedule. '.$summary['openings'].' openings and '.$summary['leaves'].' physical leaves.');

        return response()->json($this->payload($run));
    }

    public function verify(Request $request, Takeoff $takeoff, TakeoffExtractedItem $item): JsonResponse
    {
        $this->ensureEditable($request, $takeoff);
        abort_unless((int) $item->takeoff_id === (int) $takeoff->id, 404);
        $data = $request->validate([
            'verification_status' => ['required', Rule::in(['unverified', 'needs_review', 'verified'])],
        ]);
        $item->update(['verification_status' => $data['verification_status']]);

        return response()->json([
            'id' => $item->id,
            'verification_status' => $item->verification_status,
        ]);
    }

    public function verifyMany(Request $request, Takeoff $takeoff): JsonResponse
    {
        $this->ensureEditable($request, $takeoff);
        $data = $request->validate([
            'verification_status' => ['required', Rule::in(['unverified', 'needs_review', 'verified'])],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*' => ['string', 'uuid'],
        ]);
        $updated = TakeoffExtractedItem::query()
            ->where('takeoff_id', $takeoff->id)
            ->whereIn('uuid', $data['items'])
            ->update(['verification_status' => $data['verification_status']]);

        return response()->json(['updated' => $updated]);
    }

    /**
     * This drawing's own rows stay in its summary. A copy of the same opening on another drawing stays out.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function summaryItems(TakeoffAnalysisRun $run): \Illuminate\Support\Collection
    {
        $run->loadMissing('items');

        return $run->items->map(function (TakeoffExtractedItem $item): array {
            $row = $item->toArray();

            if ($item->duplicate_of_id === null) {
                $row['counted'] = true;
            }

            return $row;
        });
    }

    private function percent(TakeoffAnalysisRun $run): int
    {
        if ($run->status === 'completed') {
            return 100;
        }

        $total = (int) $run->pages_total;
        $done = min((int) $run->pages_done, $total);

        if ($total < 1 || $done < 1) {
            return 0;
        }

        return (int) floor($done * 100 / $total);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TakeoffAnalysisRun $run): array
    {
        $run->load(['pages', 'items']);
        $summary = app(DoorScheduleInventory::class)->summarize($this->summaryItems($run));

        return [
            'run' => [
                'id' => $run->id,
                'status' => $run->status,
                'mode' => $run->mode,
                'pages_total' => $run->pages_total,
                'pages_done' => $run->pages_done,
                'percent' => $this->percent($run),
                'error' => $run->error,
                'verified_at' => $run->verified_at?->format('m/d/Y g:i A'),
            ],
            'summary' => $summary,
            'pages' => $run->pages->map(fn ($page): array => [
                'page' => $page->page_number,
                'drawing_number' => $page->drawing_number,
                'sheet_title' => $page->sheet_title,
                'revision' => $page->revision_label,
                'project_name' => $page->project_name,
                'text_layer' => $page->text_layer,
                'scanned' => $page->scanned,
                'ocr_applied' => $page->ocr_applied,
                'kinds' => $page->kinds ?? [],
                'review_note' => $page->review_note,
            ])->all(),
            'items' => $run->items->map(fn (TakeoffExtractedItem $item): array => [
                'id' => $item->id,
                'page' => $item->page_number,
                'drawing_number' => $item->drawing_number,
                'schedule_row' => $item->schedule_row,
                'door_number' => $item->door_number,
                'asset_id' => $item->asset_id,
                'door_type' => $item->door_type,
                'frame_type' => $item->frame_type,
                'frame_material' => $item->frame_material,
                'frame_profile' => $item->frame_profile,
                'door_material' => $item->door_material,
                'material' => $item->material,
                'width' => $item->width,
                'opening_width' => $item->opening_width,
                'active_leaf_width' => $item->active_leaf_width,
                'inactive_leaf_width' => $item->inactive_leaf_width,
                'height' => $item->height,
                'thickness' => $item->thickness,
                'fire_rating' => $item->fire_rating,
                'head_detail' => $item->head_detail,
                'jamb_detail' => $item->jamb_detail,
                'hardware_set' => $item->hardware_set,
                'threshold' => $item->threshold,
                'specification_section' => $item->specification_section,
                'manufacturer' => $item->manufacturer,
                'comments' => $item->comments,
                'assembly' => $item->assembly,
                'leaf_count' => $item->leaf_count,
                'width_discrepancy' => $item->width_discrepancy,
                'missing_fields' => $item->missing_fields ?? [],
                'detail_references' => $item->detail_references ?? [],
                'specialty' => $item->specialty ?? [],
                'source_text' => $item->source_text,
                'confidence' => $item->confidence,
                'field_origins' => $item->field_origins,
                'verification_status' => $item->verification_status,
                'counted' => $item->counted,
                'duplicate_of_id' => $item->duplicate_of_id,
            ])->all(),
        ];
    }
}
