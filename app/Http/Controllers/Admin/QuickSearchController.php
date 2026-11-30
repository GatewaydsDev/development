<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\QuickSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuickSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys(QuickSearch::TYPES))],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        return response()->json([
            'results' => QuickSearch::search($request->user(), $data['type'], (string) ($data['q'] ?? '')),
        ]);
    }
}
