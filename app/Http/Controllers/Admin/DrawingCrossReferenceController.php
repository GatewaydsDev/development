<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesTakeoffs;
use App\Http\Controllers\Controller;
use App\Models\Takeoff;
use App\Models\TakeoffCrossDiscrepancy;
use App\Models\TakeoffCrossReference;
use App\Services\Documents\DrawingCrossReference;
use App\Support\TakeoffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DrawingCrossReferenceController extends Controller
{
    use AuthorizesTakeoffs;

    public function show(Request $request, Takeoff $takeoff): JsonResponse
    {
        abort_unless(TakeoffAccess::canView($this->takeoffUser($request)), 403);

        $reference = TakeoffCrossReference::query()
            ->where('takeoff_id', $takeoff->id)
            ->latest('id')
            ->first();

        return response()->json($reference ? $this->payload($reference) : ['reference' => null, 'discrepancies' => []]);
    }

    public function store(Request $request, Takeoff $takeoff, DrawingCrossReference $crossReference): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);

        return response()->json($this->payload($crossReference->compare($takeoff, $user)));
    }

    public function update(Request $request, Takeoff $takeoff, TakeoffCrossDiscrepancy $discrepancy): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        abort_unless((int) $discrepancy->takeoff_id === (int) $takeoff->id, 404);
        $sourceA = $discrepancy->source_a;
        $sourceB = $discrepancy->source_b;
        $description = $discrepancy->description;
        $data = $request->validate([
            'verification_status' => ['nullable', Rule::in(['unverified', 'verified'])],
            'resolution_status' => ['nullable', Rule::in(['open', 'resolved'])],
            'resolution_note' => ['nullable', 'string', 'max:2000'],
        ]);

        if (($data['resolution_status'] ?? null) === 'resolved') {
            $note = trim((string) ($data['resolution_note'] ?? ''));

            if ($note === '') {
                throw ValidationException::withMessages([
                    'resolution_note' => 'A note is required before a discrepancy can be marked resolved.',
                ]);
            }

            $discrepancy->forceFill([
                'verification_status' => 'verified',
                'resolution_status' => 'resolved',
                'resolution_note' => $note,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ])->save();
        } else {
            $fill = [];

            if (array_key_exists('verification_status', $data) && $data['verification_status'] !== null) {
                $fill['verification_status'] = $data['verification_status'];
            }

            if (($data['resolution_status'] ?? null) === 'open') {
                $fill['resolution_status'] = 'open';
                $fill['resolved_by'] = null;
                $fill['resolved_at'] = null;
            }

            if (array_key_exists('resolution_note', $data)) {
                $fill['resolution_note'] = $data['resolution_note'];
            }

            if ($fill !== []) {
                $discrepancy->forceFill($fill)->save();
            }
        }

        $discrepancy->refresh();
        abort_unless($discrepancy->source_a == $sourceA && $discrepancy->source_b == $sourceB && $discrepancy->description === $description, 409);

        return response()->json($this->payload($discrepancy->crossReference()->firstOrFail()));
    }

    private function payload(TakeoffCrossReference $reference): array
    {
        $reference->load('discrepancies');

        return [
            'reference' => [
                'id' => $reference->id,
                'created_at' => $reference->created_at?->format('m/d/Y g:i A'),
                'compared' => $reference->compared ?? [],
                'skipped' => $reference->skipped ?? [],
                'checks' => $reference->checks ?? [],
            ],
            'counts' => [
                'open' => $reference->discrepancies->where('resolution_status', 'open')->count(),
                'resolved' => $reference->discrepancies->where('resolution_status', 'resolved')->count(),
                'high' => $reference->discrepancies->where('severity', 'high')->where('resolution_status', 'open')->count(),
            ],
            'discrepancies' => $reference->discrepancies->map(fn (TakeoffCrossDiscrepancy $row): array => [
                'id' => $row->id,
                'uuid' => $row->uuid,
                'door_number' => $row->door_number,
                'check' => $row->check,
                'check_label' => DrawingCrossReference::CHECKS[$row->check] ?? $row->check,
                'kind' => $row->kind,
                'drawing_reference' => $row->drawing_reference,
                'page_number' => $row->page_number,
                'source_a' => $row->source_a,
                'source_b' => $row->source_b,
                'description' => $row->description,
                'severity' => $row->severity,
                'recommended_action' => $row->recommended_action,
                'verification_status' => $row->verification_status,
                'resolution_status' => $row->resolution_status,
                'resolution_note' => $row->resolution_note,
                'resolved_at' => $row->resolved_at?->format('m/d/Y g:i A'),
            ])->values()->all(),
        ];
    }
}
