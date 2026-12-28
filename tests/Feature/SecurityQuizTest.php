<?php

use App\Models\SecurityQuizAttempt;
use App\Models\SecurityQuizChoice;
use App\Models\SecurityQuizProfile;
use App\Models\SecurityQuizQuestion;
use App\Models\User;
use App\Services\SecurityQuizService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

function quizUser(): User
{
    return User::factory()->create([
        'permission_overrides' => ['manage-profile' => true],
    ]);
}

function quizRequest(): Request
{
    $request = Request::create('/profile', 'GET');
    $request->setLaravelSession(app('session')->driver());
    $request->session()->start();

    return $request;
}

function answerDailyQuiz(User $user, bool $correct): void
{
    $payload = app(SecurityQuizService::class)->payload($user, quizRequest());
    expect($payload['required'] ?? false)->toBeTrue();

    foreach ($payload['questions'] as $question) {
        if ($question['answered'] ?? false) {
            continue;
        }

        $choice = SecurityQuizChoice::query()
            ->where('security_quiz_question_id', $question['id'])
            ->where('is_correct', $correct)
            ->first();

        test()->actingAs($user)
            ->postJson(route('security-quiz.answers'), [
                'attempt_id' => $payload['attemptId'],
                'question_id' => $question['id'],
                'choice_id' => $choice->id,
            ])
            ->assertOk()
            ->assertJsonPath('released', false);
    }
}

test('sign-in codes and idle sessions are in the daily quiz', function () {
    foreach (['access-sign-in-codes', 'access-idle'] as $code) {
        $question = SecurityQuizQuestion::query()->where('code', $code)->first();

        expect($question)->not->toBeNull()
            ->and($question->topic)->toBe('access')
            ->and($question->is_active)->toBeTrue()
            ->and($question->choices()->where('is_correct', true)->count())->toBe(1)
            ->and($question->choices()->count())->toBe(4);
    }
});

test('guests do not receive the daily security quiz', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('securityQuiz', null));

    $this->postJson(route('security-quiz.answers'), [
        'attempt_id' => 1,
        'question_id' => 1,
        'choice_id' => 1,
    ])->assertUnauthorized();
});

test('a signed-in person gets one quiz for the day and the safe answer stays hidden', function () {
    $user = quizUser();
    $service = app(SecurityQuizService::class);

    $first = $service->payload($user, quizRequest());
    $second = $service->payload($user, quizRequest());

    expect($first['required'])->toBeTrue()
        ->and($first['attemptId'])->toBe($second['attemptId'])
        ->and($first['questions'])->toHaveCount(4)
        ->and(collect($first['questions'])->pluck('id')->all())->toBe(collect($second['questions'])->pluck('id')->all())
        ->and(collect($first['questions'])->pluck('topic')->sort()->values()->all())->toBe(['access', 'drawing', 'email', 'quote'])
        ->and($first['questions'][0]['choices'][0])->not->toHaveKey('is_correct')
        ->and(collect($first['mastery']['topics'])->pluck('code')->all())->toBe(['email', 'quote', 'drawing', 'access'])
        ->and(collect($first['mastery']['topics'])->every(fn (array $topic): bool => $topic['covered'] === false))->toBeTrue();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('securityQuiz.required', true)
            ->where('securityQuiz.attemptId', $first['attemptId'])
            ->missing('securityQuiz.questions.0.choices.0.is_correct'));
});

test('finishing the quiz stores the score and the same day does not ask again', function () {
    $user = quizUser();

    answerDailyQuiz($user, true);

    $again = app(SecurityQuizService::class)->payload($user, quizRequest());

    expect($again['required'])->toBeFalse()
        ->and(SecurityQuizAttempt::query()->where('user_id', $user->id)->where('status', 'completed')->count())->toBe(1)
        ->and(SecurityQuizProfile::query()->where('user_id', $user->id)->value('status'))->toBe('in_training');
});

test('six accurate daily quizzes across every topic qualify the person', function () {
    $user = quizUser();
    Carbon::setTestNow('2026-12-01 09:00:00');

    foreach (range(1, 6) as $day) {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00')->addDays($day - 1));
        answerDailyQuiz($user, true);
    }

    Carbon::setTestNow('2026-12-07 09:00:00');
    $next = app(SecurityQuizService::class)->payload($user, quizRequest());

    expect(SecurityQuizProfile::query()->where('user_id', $user->id)->value('status'))->toBe('proficient')
        ->and($next['required'])->toBeFalse()
        ->and($next['offerRefresher'])->toBeTrue();

    Carbon::setTestNow();
});

test('a finished quiz can be run again without changing the saved daily score', function () {
    $user = quizUser();
    answerDailyQuiz($user, true);

    $daily = SecurityQuizAttempt::query()->where('user_id', $user->id)->where('source', 'daily')->first();

    expect(app(SecurityQuizService::class)->payload($user, quizRequest()))
        ->toMatchArray([
            'required' => false,
            'offerRefresher' => true,
        ]);

    $this->actingAs($user)->post(route('security-quiz.refresher'))->assertRedirect();

    $replay = app(SecurityQuizService::class)->payload($user, quizRequest());

    expect($replay['required'])->toBeTrue()
        ->and($replay['attemptId'])->not->toBe($daily->id);

    answerDailyQuiz($user, false);

    expect(SecurityQuizAttempt::query()->find($daily->id)->score_percent)->toBe($daily->score_percent)
        ->and(SecurityQuizAttempt::query()->find($replay['attemptId'])->status)->toBe('completed');

    app(SecurityQuizService::class)->startRefresher($user);

    $another = app(SecurityQuizService::class)->payload($user, quizRequest());

    expect($another['required'])->toBeTrue()
        ->and($another['attemptId'])->toBe($replay['attemptId'])
        ->and(collect($another['questions'])->every(fn (array $question): bool => $question['answered'] === false))->toBeTrue();
});

test('production hides another run and keeps the saved daily score', function () {
    $user = quizUser();
    answerDailyQuiz($user, true);
    $previous = app()['env'];
    app()['env'] = 'production';

    try {
        $payload = app(SecurityQuizService::class)->payload($user, quizRequest());

        expect($payload['required'])->toBeFalse()
            ->and($payload['offerRefresher'])->toBeFalse()
            ->and($payload['allowReplay'])->toBeFalse();

        $this->actingAs($user)->post(route('security-quiz.refresher'))->assertRedirect();

        expect(SecurityQuizAttempt::query()->where('user_id', $user->id)->where('source', 'refresher')->count())->toBe(0);
    } finally {
        app()['env'] = $previous;
    }
});

test('a missing question releases the quiz instead of trapping the person', function () {
    $user = quizUser();
    $payload = app(SecurityQuizService::class)->payload($user, quizRequest());
    $question = $payload['questions'][0];
    $choice = $question['choices'][0];

    SecurityQuizQuestion::query()->whereKey($question['id'])->delete();

    $this->actingAs($user)
        ->postJson(route('security-quiz.answers'), [
            'attempt_id' => $payload['attemptId'],
            'question_id' => $question['id'],
            'choice_id' => $choice['id'],
        ])
        ->assertOk()
        ->assertJsonPath('released', true);

    expect(SecurityQuizAttempt::query()->find($payload['attemptId'])->status)->toBe('released');

    $next = app(SecurityQuizService::class)->payload($user, quizRequest());

    expect($next['required'])->toBeFalse();
});

test('an administrator can review quiz progress and reset training', function () {
    $learner = quizUser();
    answerDailyQuiz($learner, true);

    SecurityQuizProfile::query()->where('user_id', $learner->id)->update([
        'status' => 'proficient',
        'qualified_at' => now(),
    ]);

    $staff = User::factory()->create([
        'permission_overrides' => ['view-security-manual' => true],
    ]);
    $admin = User::factory()->create(['is_master' => true]);
    $outsider = User::factory()->create([
        'permission_overrides' => ['view-security-manual' => false],
    ]);

    $this->actingAs($outsider)
        ->get(route('admin.security-quiz.index'))
        ->assertForbidden();

    $this->actingAs($staff)
        ->get(route('admin.security-quiz.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canReset', false)
            ->where('people', fn ($people): bool => collect($people)->contains(
                fn (array $person): bool => $person['email'] === $learner->email && $person['status'] === 'proficient',
            )));

    $this->actingAs($admin)
        ->post(route('admin.security-quiz.reset', $learner))
        ->assertRedirect();

    $profile = SecurityQuizProfile::query()->where('user_id', $learner->id)->first();

    expect($profile->status)->toBe('in_training')
        ->and($profile->qualified_at)->toBeNull()
        ->and($profile->reset_at)->not->toBeNull();
});

test('not today keeps security practice hidden after the app is opened again', function () {
    $user = quizUser();
    answerDailyQuiz($user, true);
    SecurityQuizProfile::query()->where('user_id', $user->id)->update([
        'status' => SecurityQuizProfile::PROFICIENT,
    ]);

    expect(app(SecurityQuizService::class)->payload($user, quizRequest())['offerRefresher'])->toBeTrue();

    $this->actingAs($user)
        ->postJson(route('security-quiz.dismiss'))
        ->assertNoContent();

    expect(app(SecurityQuizService::class)->payload($user, quizRequest())['offerRefresher'])->toBeFalse();

    Carbon::setTestNow(now()->addDay());

    expect(app(SecurityQuizService::class)->payload($user, quizRequest())['offerRefresher'])->toBeTrue();

    Carbon::setTestNow();
});
