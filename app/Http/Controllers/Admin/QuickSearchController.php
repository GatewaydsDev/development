<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\QuickSearchGuide;
use App\Support\QuickSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuickSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', Rule::in(array_keys(QuickSearch::TYPES))],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $term = (string) ($data['q'] ?? '');

        if (! filled($data['type'] ?? null)) {
            return response()->json([
                'groups' => QuickSearch::searchAll($request->user(), $term),
            ]);
        }

        return response()->json([
            'results' => QuickSearch::search($request->user(), $data['type'], $term),
        ]);
    }

    public function guide(Request $request, QuickSearchGuide $guide): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:180'],
        ]);

        return response()->json($guide->answer($request->user(), $data['q']));
    }
}
