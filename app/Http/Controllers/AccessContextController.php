<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccessContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccessContextController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'user_level_id' => ['required', 'integer'],
            'company_id' => ['nullable', 'integer'],
            'client_company_id' => ['nullable', 'integer'],
        ]);

        AccessContext::switch(
            $user,
            (int) $validated['user_level_id'],
            isset($validated['company_id']) ? (int) $validated['company_id'] : null,
            isset($validated['client_company_id']) ? (int) $validated['client_company_id'] : null,
            $request,
        );

        return back()->with('success', 'Access context updated.');
    }
}
