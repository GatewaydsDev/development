<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Takeoff;
use App\Models\TakeoffDocument;
use App\Services\Documents\Drawing\DrawingDetectionService;
use App\Services\UserActivityLogger;
use App\Support\NdaAccess;
use App\Support\TakeoffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DrawingDetectionController extends Controller
{
    public function store(
        Request $request,
        Takeoff $takeoff,
        TakeoffDocument $document,
        DrawingDetectionService $detections,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user && TakeoffAccess::canViewDrawings($user), 403);
        abort_unless((int) $document->takeoff_id === (int) $takeoff->id, 404);
        $this->authorize('view', $document);

        $data = $request->validate([
            'page' => ['required', 'integer', 'min:1', 'max:500'],
            'categories' => ['required', 'array', 'min:1', 'max:12'],
            'categories.*' => ['required', 'string', 'max:40'],
        ]);

        if ($document->page_count && (int) $data['page'] > (int) $document->page_count) {
            return response()->json([
                'provider' => null,
                'configured' => true,
                'message' => 'That page is not in this drawing.',
                'detections' => [],
            ], 422);
        }

        $path = Storage::disk(config('takeoffs.disk'))->path($document->storage_path);

        if (! is_file($path)) {
            return response()->json([
                'provider' => null,
                'configured' => true,
                'message' => 'The drawing file could not be opened.',
                'detections' => [],
            ], 404);
        }

        app(UserActivityLogger::class)->logFileAccess($user, $request, 'preview', $document, NdaAccess::fileMetadata($takeoff));

        return response()->json($detections->detect($path, (int) $data['page'], $data['categories']));
    }
}
