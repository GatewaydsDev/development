<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Support\EmployeeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless(
            $user?->hasPermission('create-users')
            || $user?->hasPermission('update-users')
            || EmployeeAccess::canCreate($user)
            || EmployeeAccess::canUpdate($user),
            403,
        );

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Language::class, 'name'),
            ],
        ]);

        Language::createFromName($validated['name']);

        return back()->with('success', 'Language added successfully.');
    }
}
