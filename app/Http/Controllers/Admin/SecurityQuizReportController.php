<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SecurityQuizService;
use App\Support\SecurityManualAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SecurityQuizReportController extends Controller
{
    public function __construct(private readonly SecurityQuizService $quizzes) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && SecurityManualAccess::canView($user), 403);

        return Inertia::render('Admin/SecurityQuiz/Index', [
            ...$this->quizzes->report(),
            'canReset' => SecurityManualAccess::canManage($user),
        ]);
    }

    public function reset(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && SecurityManualAccess::canManage($actor), 403);
        $this->quizzes->reset($user);

        return back()->with('success', $user->name.' is back in security training.');
    }
}
