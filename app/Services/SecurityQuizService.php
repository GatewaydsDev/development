<?php

namespace App\Services;

use App\Models\SecurityQuizAttempt;
use App\Models\SecurityQuizChoice;
use App\Models\SecurityQuizProfile;
use App\Models\SecurityQuizQuestion;
use App\Models\SecurityQuizResponse;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Daily security practice for signed-in people.
 *
 * The question count and the mastery rule live in config/security_quiz.php.
 * One pending daily quiz is stored per person per calendar day, so a refresh
 * or another tab returns the same questions. Guests are not given a quiz.
 * A qualified person is not blocked. Running the quiz again is available
 * outside production, so a developer can review the score and the result.
 * If the bank or the database fails, the failure is logged and the quiz is
 * left off, or the open attempt is released, so work can continue.
 */
class SecurityQuizService
{
    /**
     * @return array<string, mixed>
     */
    public function payload(User $user, Request $request): array
    {
        try {
            if ($request->hasSession() && $request->session()->has('impersonator_id')) {
                return $this->withReplay($this->idle());
            }

            if ($user->level?->isClientLevel() || $user->activeLevel()?->isClientLevel()) {
                return $this->withReplay($this->idle());
            }

            return $this->withReplay($this->buildPayload($user));
        } catch (Throwable $exception) {
            Log::warning('Daily security quiz could not be prepared.', [
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            return $this->withReplay($this->idle());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function answer(User $user, int $attemptId, int $questionId, int $choiceId): array
    {
        try {
            return $this->recordAnswer($user, $attemptId, $questionId, $choiceId);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('Daily security quiz answer could not be saved.', [
                'user_id' => $user->id,
                'attempt_id' => $attemptId,
                'message' => $exception->getMessage(),
            ]);

            $this->releaseAttempt($user, $attemptId);

            return [
                'released' => true,
                'message' => 'The quiz could not be saved, so it has been set aside for today.',
            ];
        }
    }

    public function startRefresher(User $user): void
    {
        if (! $this->replayAllowed()) {
            return;
        }

        $profile = $this->profile($user);
        $today = $this->today($user);
        $daily = $this->attempt($user, $today, SecurityQuizAttempt::SOURCE_DAILY);

        if ($profile->status !== SecurityQuizProfile::PROFICIENT && $daily?->status !== SecurityQuizAttempt::STATUS_COMPLETED && $daily?->status !== SecurityQuizAttempt::STATUS_RELEASED) {
            return;
        }

        $existing = $this->attempt($user, $today, SecurityQuizAttempt::SOURCE_REFRESHER);

        if ($existing?->status === SecurityQuizAttempt::STATUS_PENDING) {
            return;
        }

        $presented = $this->presentableQuestions($user);

        if ($presented === []) {
            return;
        }

        if ($existing instanceof SecurityQuizAttempt) {
            $existing->responses()->delete();
            $existing->forceFill([
                'status' => SecurityQuizAttempt::STATUS_PENDING,
                'presented' => $presented,
                'question_count' => count($presented),
                'correct_count' => null,
                'score_percent' => null,
                'completed_at' => null,
                'started_at' => now(),
            ])->save();

            return;
        }

        $this->createAttempt($user, $today, SecurityQuizAttempt::SOURCE_REFRESHER);
    }

    public function dismissRefresher(User $user): void
    {
        $this->profile($user)->forceFill([
            'refresher_dismissed_on' => $this->today($user),
        ])->save();
    }

    public function reset(User $user): void
    {
        $profile = $this->profile($user);
        $profile->forceFill([
            'status' => SecurityQuizProfile::IN_TRAINING,
            'qualified_at' => null,
            'reset_at' => now(),
        ])->save();
    }

    /**
     * @return array{settings: array<string, int>, counts: array<string, int>, people: list<array<string, mixed>>}
     */
    public function report(): array
    {
        $profiles = SecurityQuizProfile::query()
            ->with('user:id,uuid,name,email')
            ->orderBy('status')
            ->orderBy('user_id')
            ->get();
        $userIds = $profiles->pluck('user_id');
        $attempts = SecurityQuizAttempt::query()
            ->whereIn('user_id', $userIds)
            ->where('status', SecurityQuizAttempt::STATUS_COMPLETED)
            ->orderByDesc('completed_at')
            ->get();
        $responses = SecurityQuizResponse::query()
            ->select([
                'security_quiz_responses.is_correct',
                'security_quiz_responses.security_quiz_attempt_id',
                'security_quiz_questions.topic',
                'security_quiz_attempts.user_id',
                'security_quiz_attempts.completed_at',
            ])
            ->join('security_quiz_attempts', 'security_quiz_attempts.id', '=', 'security_quiz_responses.security_quiz_attempt_id')
            ->join('security_quiz_questions', 'security_quiz_questions.id', '=', 'security_quiz_responses.security_quiz_question_id')
            ->whereIn('security_quiz_attempts.user_id', $userIds)
            ->where('security_quiz_attempts.status', SecurityQuizAttempt::STATUS_COMPLETED)
            ->get();

        $people = $profiles
            ->filter(fn (SecurityQuizProfile $profile): bool => $profile->user !== null)
            ->map(function (SecurityQuizProfile $profile) use ($attempts, $responses): array {
                $mine = $attempts->where('user_id', $profile->user_id)
                    ->filter(fn (SecurityQuizAttempt $attempt): bool => $this->countsAfterReset($attempt, $profile));
                $daily = $mine->where('source', SecurityQuizAttempt::SOURCE_DAILY);
                $asked = (int) $daily->sum('question_count');
                $correct = (int) $daily->sum('correct_count');
                $topics = [];

                foreach (config('security_quiz.topics', []) as $topic) {
                    $rows = $responses->where('user_id', $profile->user_id)
                        ->where('topic', $topic)
                        ->filter(function ($row) use ($profile): bool {
                            if ($row->completed_at === null) {
                                return false;
                            }

                            if ($profile->reset_at === null) {
                                return true;
                            }

                            return Carbon::parse($row->completed_at)->greaterThan($profile->reset_at);
                        });
                    $topics[$topic] = [
                        'correct' => $rows->where('is_correct', true)->count(),
                        'total' => $rows->count(),
                    ];
                }

                return [
                    'id' => $profile->user->uuid,
                    'name' => $profile->user->name,
                    'email' => $profile->user->email,
                    'status' => $profile->status,
                    'qualifiedAt' => $profile->qualified_at?->toIso8601String(),
                    'accuracy' => $asked > 0 ? (int) round(($correct / $asked) * 100) : 0,
                    'completedQuizzes' => $daily->count(),
                    'recent' => $mine->take(5)->map(fn (SecurityQuizAttempt $attempt): array => [
                        'date' => $attempt->quiz_on?->toDateString(),
                        'percent' => $attempt->score_percent,
                        'source' => $attempt->source,
                    ])->values()->all(),
                    'topics' => $topics,
                ];
            })
            ->values();

        return [
            'settings' => [
                'questionsPerDay' => $this->questionCount(),
                'minimumQuizzes' => $this->minimumQuizzes(),
                'masteryPercent' => $this->masteryPercent(),
            ],
            'counts' => [
                'inTraining' => $people->where('status', SecurityQuizProfile::IN_TRAINING)->count(),
                'proficient' => $people->where('status', SecurityQuizProfile::PROFICIENT)->count(),
            ],
            'people' => $people->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(User $user): array
    {
        $profile = SecurityQuizProfile::query()->where('user_id', $user->id)->first();
        $today = $this->today($user);
        $refresher = $this->attempt($user, $today, SecurityQuizAttempt::SOURCE_REFRESHER);

        if ($this->replayAllowed() && $refresher?->status === SecurityQuizAttempt::STATUS_PENDING) {
            return $this->present($user, $refresher, true);
        }

        if ($profile?->status === SecurityQuizProfile::PROFICIENT) {
            return [
                'required' => false,
                'offerRefresher' => $this->shouldOfferRefresher($user, $profile),
                'mastery' => $this->mastery($user, $profile),
            ];
        }

        $daily = $this->attempt($user, $today, SecurityQuizAttempt::SOURCE_DAILY);

        if ($daily?->status === SecurityQuizAttempt::STATUS_PENDING) {
            return $this->present($user, $daily, true);
        }

        if ($daily instanceof SecurityQuizAttempt) {
            return [
                'required' => false,
                'offerRefresher' => $this->shouldOfferRefresher($user, $profile),
                'mastery' => $this->mastery($user, $profile),
            ];
        }

        $created = $this->createAttempt($user, $today, SecurityQuizAttempt::SOURCE_DAILY);

        if (! $created instanceof SecurityQuizAttempt) {
            return $this->idle();
        }

        return $this->present($user, $created, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function recordAnswer(User $user, int $attemptId, int $questionId, int $choiceId): array
    {
        $attempt = SecurityQuizAttempt::query()
            ->whereKey($attemptId)
            ->where('user_id', $user->id)
            ->first();

        if (! $attempt instanceof SecurityQuizAttempt || $attempt->status !== SecurityQuizAttempt::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'attempt_id' => 'This security quiz is no longer open.',
            ]);
        }

        $presented = collect($attempt->presented);
        $slot = $presented->first(fn (array $item): bool => (int) ($item['question_id'] ?? 0) === $questionId);

        if (! is_array($slot) || ! in_array($choiceId, array_map('intval', $slot['choice_ids'] ?? []), true)) {
            throw ValidationException::withMessages([
                'choice_id' => 'Choose one of the answers for this question.',
            ]);
        }

        $question = SecurityQuizQuestion::query()->with('choices')->find($questionId);
        $choice = SecurityQuizChoice::query()->whereKey($choiceId)->where('security_quiz_question_id', $questionId)->first();

        if (! $question instanceof SecurityQuizQuestion || ! $choice instanceof SecurityQuizChoice) {
            $this->releaseAttempt($user, $attempt->id);

            return [
                'released' => true,
                'message' => 'This quiz question is no longer available, so the quiz has been set aside for today.',
            ];
        }

        try {
            $response = SecurityQuizResponse::query()->firstOrCreate(
                [
                    'security_quiz_attempt_id' => $attempt->id,
                    'security_quiz_question_id' => $question->id,
                ],
                [
                    'security_quiz_choice_id' => $choice->id,
                    'is_correct' => $choice->is_correct,
                    'answered_at' => now(),
                ],
            );
        } catch (UniqueConstraintViolationException) {
            $response = SecurityQuizResponse::query()
                ->where('security_quiz_attempt_id', $attempt->id)
                ->where('security_quiz_question_id', $question->id)
                ->firstOrFail();
        }

        $correctChoice = $question->choices->firstWhere('is_correct', true);
        $answered = $attempt->responses()->count();
        $finished = $answered >= count($attempt->presented);

        if ($finished && $attempt->status === SecurityQuizAttempt::STATUS_PENDING) {
            $correct = $attempt->responses()->where('is_correct', true)->count();
            $total = max(1, count($attempt->presented));
            $attempt->forceFill([
                'status' => SecurityQuizAttempt::STATUS_COMPLETED,
                'correct_count' => $correct,
                'score_percent' => (int) round(($correct / $total) * 100),
                'completed_at' => now(),
            ])->save();
            $this->refreshProfile($user);
        }

        $attempt->refresh();
        $profile = SecurityQuizProfile::query()->where('user_id', $user->id)->first();

        return [
            'released' => false,
            'correct' => (bool) $response->is_correct,
            'code' => $question->code,
            'explanation' => $question->explanation,
            'selectedChoiceId' => $response->security_quiz_choice_id,
            'correctChoiceId' => $correctChoice?->id,
            'finished' => $attempt->status === SecurityQuizAttempt::STATUS_COMPLETED,
            'today' => [
                'correct' => (int) $attempt->correct_count,
                'total' => (int) $attempt->question_count,
                'percent' => (int) $attempt->score_percent,
            ],
            'mastery' => $this->mastery($user, $profile),
        ];
    }

    private function createAttempt(User $user, string $day, string $source): ?SecurityQuizAttempt
    {
        $presented = $this->presentableQuestions($user);

        if ($presented === []) {
            Log::warning('Daily security quiz has no active questions.', [
                'user_id' => $user->id,
            ]);

            return null;
        }

        $attributes = [
            'user_id' => $user->id,
            'quiz_on' => $day,
            'source' => $source,
        ];
        $values = [
            'status' => SecurityQuizAttempt::STATUS_PENDING,
            'presented' => $presented,
            'question_count' => count($presented),
            'started_at' => now(),
        ];

        try {
            $attempt = SecurityQuizAttempt::query()->create([...$attributes, ...$values]);
        } catch (UniqueConstraintViolationException) {
            $attempt = $this->attempt($user, $day, $source);
        }

        $this->profile($user);

        return $attempt;
    }

    /**
     * @return list<array{question_id: int, choice_ids: list<int>}>
     */
    private function presentableQuestions(User $user): array
    {
        $recentIds = SecurityQuizResponse::query()
            ->whereIn('security_quiz_attempt_id', SecurityQuizAttempt::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->limit(14)
                ->select('id'))
            ->pluck('security_quiz_question_id')
            ->all();
        $picked = [];
        $topics = array_values(array_filter(
            (array) config('security_quiz.topics', []),
            fn (mixed $topic): bool => is_string($topic) && $topic !== '',
        ));
        $needed = $this->questionCount();

        foreach ($topics as $topic) {
            if (count($picked) >= $needed) {
                break;
            }

            $pickedIds = array_map(fn (SecurityQuizQuestion $question): int => $question->id, $picked);
            $question = $this->nextQuestion($topic, array_merge($recentIds, $pickedIds))
                ?? $this->nextQuestion($topic, $pickedIds);

            if ($question instanceof SecurityQuizQuestion) {
                $picked[] = $question;
            }
        }

        while (count($picked) < $needed) {
            $question = $this->nextQuestion(null, array_map(fn (SecurityQuizQuestion $question): int => $question->id, $picked));

            if (! $question instanceof SecurityQuizQuestion) {
                break;
            }

            $picked[] = $question;
        }

        return array_values(array_map(function (SecurityQuizQuestion $question): array {
            $choiceIds = $question->choices->pluck('id')->map(fn ($id): int => (int) $id)->all();
            shuffle($choiceIds);

            return [
                'question_id' => $question->id,
                'choice_ids' => $choiceIds,
            ];
        }, $picked));
    }

    /**
     * @param  list<int>  $except
     */
    private function nextQuestion(?string $topic, array $except): ?SecurityQuizQuestion
    {
        $question = SecurityQuizQuestion::query()
            ->with('choices')
            ->where('is_active', true)
            ->when($except !== [], fn ($query) => $query->whereNotIn('id', $except))
            ->when($topic !== null, fn ($query) => $query->where('topic', $topic))
            ->whereHas('choices')
            ->inRandomOrder()
            ->first();

        return $question instanceof SecurityQuizQuestion ? $question : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user, SecurityQuizAttempt $attempt, bool $required): array
    {
        $presented = collect($attempt->presented);
        $questions = SecurityQuizQuestion::query()
            ->with('choices')
            ->whereIn('id', $presented->pluck('question_id'))
            ->get()
            ->keyBy('id');
        $answered = $attempt->responses()->pluck('security_quiz_question_id')->map(fn ($id): int => (int) $id)->all();
        $cards = [];

        foreach ($presented as $slot) {
            if (! is_array($slot)) {
                continue;
            }

            $question = $questions->get($slot['question_id'] ?? 0);

            if (! $question instanceof SecurityQuizQuestion) {
                continue;
            }

            $choiceIds = array_map('intval', $slot['choice_ids'] ?? []);
            $byId = $question->choices->keyBy('id');
            $cards[] = [
                'id' => $question->id,
                'code' => $question->code,
                'topic' => $question->topic,
                'prompt' => $question->prompt,
                'answered' => in_array($question->id, $answered, true),
                'choices' => array_values(array_filter(array_map(function (int $choiceId) use ($byId): ?array {
                    $choice = $byId->get($choiceId);

                    if (! $choice instanceof SecurityQuizChoice) {
                        return null;
                    }

                    return [
                        'id' => $choice->id,
                        'code' => $choice->code,
                        'label' => $choice->label,
                    ];
                }, $choiceIds))),
            ];
        }

        if ($cards === []) {
            $this->releaseAttempt($user, $attempt->id);

            return $this->idle();
        }

        $profile = SecurityQuizProfile::query()->where('user_id', $user->id)->first();

        return [
            'required' => $required && collect($cards)->contains(fn (array $card): bool => $card['answered'] === false),
            'offerRefresher' => false,
            'attemptId' => $attempt->id,
            'questions' => $cards,
            'mastery' => $this->mastery($user, $profile),
        ];
    }

    private function refreshProfile(User $user): void
    {
        $profile = $this->profile($user);
        $mastery = $this->mastery($user, $profile);
        $qualified = $mastery['qualified'];
        $profile->forceFill([
            'status' => $qualified ? SecurityQuizProfile::PROFICIENT : SecurityQuizProfile::IN_TRAINING,
            'qualified_at' => $qualified ? ($profile->qualified_at ?? now()) : null,
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function mastery(User $user, ?SecurityQuizProfile $profile): array
    {
        $attempts = SecurityQuizAttempt::query()
            ->where('user_id', $user->id)
            ->where('source', SecurityQuizAttempt::SOURCE_DAILY)
            ->where('status', SecurityQuizAttempt::STATUS_COMPLETED)
            ->when($profile?->reset_at, fn ($query) => $query->where('completed_at', '>', $profile->reset_at))
            ->get();
        $asked = (int) $attempts->sum('question_count');
        $correct = (int) $attempts->sum('correct_count');
        $topics = SecurityQuizResponse::query()
            ->whereIn('security_quiz_attempt_id', $attempts->pluck('id'))
            ->join('security_quiz_questions', 'security_quiz_questions.id', '=', 'security_quiz_responses.security_quiz_question_id')
            ->distinct()
            ->pluck('security_quiz_questions.topic')
            ->filter(fn ($topic): bool => is_string($topic))
            ->values();
        $requiredTopics = array_values((array) config('security_quiz.topics', []));
        $accuracy = $asked > 0 ? (int) round(($correct / $asked) * 100) : 0;
        $qualified = $attempts->count() >= $this->minimumQuizzes()
            && $accuracy >= $this->masteryPercent()
            && count(array_diff($requiredTopics, $topics->all())) === 0;

        return [
            'status' => $qualified ? SecurityQuizProfile::PROFICIENT : SecurityQuizProfile::IN_TRAINING,
            'qualified' => $qualified,
            'completedQuizzes' => $attempts->count(),
            'requiredQuizzes' => $this->minimumQuizzes(),
            'accuracy' => $accuracy,
            'target' => $this->masteryPercent(),
            'topicsCovered' => $topics->count(),
            'topicsRequired' => count($requiredTopics),
            'topics' => array_map(fn (string $topic): array => [
                'code' => $topic,
                'covered' => in_array($topic, $topics->all(), true),
            ], $requiredTopics),
        ];
    }

    private function releaseAttempt(User $user, int $attemptId): void
    {
        SecurityQuizAttempt::query()
            ->whereKey($attemptId)
            ->where('user_id', $user->id)
            ->where('status', SecurityQuizAttempt::STATUS_PENDING)
            ->update([
                'status' => SecurityQuizAttempt::STATUS_RELEASED,
                'completed_at' => now(),
            ]);
    }

    private function attempt(User $user, string $day, string $source): ?SecurityQuizAttempt
    {
        return SecurityQuizAttempt::query()
            ->where('user_id', $user->id)
            ->whereDate('quiz_on', $day)
            ->where('source', $source)
            ->first();
    }

    private function profile(User $user): SecurityQuizProfile
    {
        return SecurityQuizProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => SecurityQuizProfile::IN_TRAINING],
        );
    }

    private function countsAfterReset(SecurityQuizAttempt $attempt, SecurityQuizProfile $profile): bool
    {
        if ($attempt->completed_at === null) {
            return false;
        }

        if ($profile->reset_at === null) {
            return true;
        }

        return $attempt->completed_at->greaterThan($profile->reset_at);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withReplay(array $payload): array
    {
        $payload['allowReplay'] = $this->replayAllowed();

        if (! $this->replayAllowed()) {
            $payload['offerRefresher'] = false;
        }

        return $payload;
    }

    private function replayAllowed(): bool
    {
        return ! app()->isProduction();
    }

    private function shouldOfferRefresher(User $user, ?SecurityQuizProfile $profile): bool
    {
        if (! $this->replayAllowed() || $this->dismissedToday($user, $profile)) {
            return false;
        }

        return true;
    }

    private function dismissedToday(User $user, ?SecurityQuizProfile $profile): bool
    {
        $dismissed = $profile?->refresher_dismissed_on;

        if ($dismissed instanceof \DateTimeInterface) {
            $dismissed = $dismissed->format('Y-m-d');
        }

        return is_string($dismissed) && $dismissed !== '' && $dismissed === $this->today($user);
    }

    /**
     * @return array{required: bool, offerRefresher: bool}
     */
    private function idle(): array
    {
        return [
            'required' => false,
            'offerRefresher' => false,
        ];
    }

    private function today(User $user): string
    {
        $timezone = is_string($user->timezone) && $user->timezone !== ''
            ? $user->timezone
            : (string) config('app.timezone');

        try {
            return now($timezone)->toDateString();
        } catch (Throwable) {
            return now()->toDateString();
        }
    }

    private function questionCount(): int
    {
        return min(5, max(3, (int) config('security_quiz.questions_per_day', 4)));
    }

    private function minimumQuizzes(): int
    {
        return min(7, max(5, (int) config('security_quiz.minimum_quizzes', 6)));
    }

    private function masteryPercent(): int
    {
        return min(85, max(80, (int) config('security_quiz.mastery_percent', 85)));
    }
}
