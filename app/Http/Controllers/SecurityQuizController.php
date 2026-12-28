<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\SecurityQuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SecurityQuizController extends Controller
{
    public function __construct(private readonly SecurityQuizService $quizzes) {}

    public function answer(Request $request): JsonResponse
    {
        $user = $this->person($request);
        $validated = $request->validate([
            'attempt_id' => ['required', 'integer'],
            'question_id' => ['required', 'integer'],
            'choice_id' => ['required', 'integer'],
        ]);

        return response()->json($this->quizzes->answer(
            $user,
            (int) $validated['attempt_id'],
            (int) $validated['question_id'],
            (int) $validated['choice_id'],
        ));
    }

    public function refresher(Request $request): RedirectResponse
    {
        $this->quizzes->startRefresher($this->person($request));

        return back();
    }

    public function dismiss(Request $request): JsonResponse
    {
        $this->quizzes->dismissRefresher($this->person($request));

        return response()->json(null, 204);
    }

    private function person(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);
        abort_if($user->level?->isClientLevel() || $user->activeLevel()?->isClientLevel(), 403);

        return $user;
    }
}
