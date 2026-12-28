<?php

namespace App\Http\Controllers;

use App\Services\GeoapifyAddressAutocomplete;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressAutocompleteController extends Controller
{
    public function __invoke(Request $request, GeoapifyAddressAutocomplete $addresses): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) > 200) {
            $query = mb_substr($query, 0, 200);
        }

        return response()->json([
            'items' => $addresses->search($query),
        ]);
    }
}
