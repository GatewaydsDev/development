<?php

namespace App\Http\Controllers;

use App\Exceptions\AiDraftException;
use App\Models\User;
use App\Services\AiAssistantService;
use App\Services\AssistantReadyChecks;
use App\Services\AssistantSearchHistory;
use App\Services\EmailComposeCommand;
use App\Services\QuickSearchGuide;
use App\Services\UserActivityLogger;
use App\Support\AiSecretScanner;
use App\Support\LeadAssistantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AiAssistantController extends Controller
{
    public function index(Request $request, AssistantSearchHistory $history): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasPermission('view-dashboard')) {
            abort(403);
        }

        return response()->json(['searches' => $history->recent($user)]);
    }

    public function store(Request $request, AiAssistantService $assistant, AiSecretScanner $scanner, UserActivityLogger $audit, AssistantSearchHistory $history): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasPermission('view-dashboard')) {
            abort(403);
        }

        $buckets = [
            'ai-chat:user:'.$user->getAuthIdentifier(),
            'ai-chat:ip:'.$request->ip(),
        ];

        foreach ($buckets as $bucket) {
            if (RateLimiter::tooManyAttempts($bucket, 20)) {
                return response()->json([
                    'message' => 'Too many assistant messages. Try again in a minute.',
                ], 429);
            }
        }

        foreach ($buckets as $bucket) {
            RateLimiter::hit($bucket, 60);
        }

        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:8'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:4000'],
            'context' => ['sometimes', 'array'],
            'context.page' => ['nullable', 'string', 'max:300'],
        ]);

        $turns = array_map(fn (array $message): array => [
            'role' => $message['role'],
            'content' => trim($message['content']),
        ], $validated['messages']);
        $latest = $turns[array_key_last($turns)];

        if ($latest['role'] !== 'user' || $latest['content'] === '') {
            return response()->json(['message' => 'Send a message to the assistant.'], 422);
        }

        $characters = 0;

        foreach ($turns as $turn) {
            $characters += mb_strlen($turn['content']);
            $rule = $scanner->detect($turn['content']);

            if ($rule !== null) {
                $this->audit($audit, $user, $request, true, $rule, $characters, count($turns), null, null);

                return response()->json([
                    'message' => 'Remove passwords, keys, or government identifiers before sending.',
                ], 422);
            }
        }

        $searches = $history->remember($user, $latest['content']);
        $page = $validated['context']['page'] ?? null;
        $leadContext = LeadAssistantContext::forPage($user, $page) ?? LeadAssistantContext::forComposeRecipient($user, $page);
        $compose = app(EmailComposeCommand::class)->match($user, $latest['content'], $leadContext);

        if ($compose !== null) {
            $this->audit($audit, $user, $request, false, null, $characters, count($turns), null, null, 'compose');

            return response()->json([
                'reply' => $compose['reply'],
                'open' => $compose['open'],
                'searches' => $searches,
            ]);
        }

        $ready = app(AssistantReadyChecks::class)->match($user, $latest['content']);

        if ($ready !== null) {
            $this->audit($audit, $user, $request, false, null, $characters, count($turns), null, null, 'ready');

            return response()->json([
                ...$ready,
                'searches' => $searches,
            ]);
        }

        try {
            $result = $assistant->reply($turns, $leadContext?->prompt());
        } catch (AiDraftException $exception) {
            $offline = $this->offlineReply($user, $latest['content'], $exception);

            if ($offline !== null) {
                $this->audit($audit, $user, $request, false, null, $characters, count($turns), null, null, 'offline');

                return response()->json(['reply' => $offline, 'searches' => $searches]);
            }

            $this->audit($audit, $user, $request, false, null, $characters, count($turns), null, null, 'error');

            return response()->json([
                'message' => $exception->getMessage(),
                'searches' => $searches,
            ], $exception->status);
        }

        $this->audit(
            $audit,
            $user,
            $request,
            false,
            null,
            $characters,
            count($turns),
            $result['prompt_tokens'],
            $result['completion_tokens'],
        );

        return response()->json(['reply' => $result['reply'], 'searches' => $searches]);
    }

    private function offlineReply(User $user, string $question, AiDraftException $exception): ?string
    {
        if (! in_array($exception->status, [402, 502, 503], true)) {
            return null;
        }

        $guide = app(QuickSearchGuide::class)->offline($user, $question);
        $lines = [trim((string) ($guide['answer'] ?? ''))];

        foreach ($guide['links'] as $link) {
            $title = trim((string) ($link['title'] ?? ''));
            $href = trim((string) ($link['href'] ?? ''));
            $safe = str_starts_with($href, '/') || preg_match('#^https?://#i', $href) === 1;

            if ($title !== '' && $safe) {
                $lines[] = '- ['.$title.']('.$href.')';
            }
        }

        return count($lines) > 1 ? implode("\n", array_filter($lines)) : null;
    }

    private function audit(
        UserActivityLogger $audit,
        User $user,
        Request $request,
        bool $blocked,
        ?string $rule,
        int $characters,
        int $turns,
        ?int $promptTokens,
        ?int $completionTokens,
        string $outcome = 'ok',
    ): void {
        $audit->log(
            user: $user,
            eventType: 'ai_assistant',
            action: $blocked ? 'blocked assistant message' : 'asked assistant',
            description: $blocked
                ? 'Blocked an assistant message that looked like a secret.'
                : ($outcome === 'error' ? 'The assistant request failed.' : 'Asked the internal assistant.'),
            request: $request,
            metadata: array_filter([
                'blocked' => $blocked,
                'rule' => $rule,
                'outcome' => $outcome,
                'prompt_chars' => $characters,
                'turns' => $turns,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
            ], fn (mixed $value): bool => $value !== null),
            pageName: 'AI Assistant',
        );
    }
}
