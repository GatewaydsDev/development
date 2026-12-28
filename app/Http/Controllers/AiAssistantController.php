<?php

namespace App\Http\Controllers;

use App\Exceptions\AiDraftException;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Services\AiAssistantService;
use App\Services\AssistantReadyChecks;
use App\Services\AssistantSearchHistory;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Services\EmailComposeCommand;
use App\Services\EmailTemplateCreateCommand;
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
            'context.compose' => ['sometimes', 'array'],
            'context.compose.to' => ['nullable', 'string', 'max:500'],
            'context.compose.subject' => ['nullable', 'string', 'max:255'],
            'context.compose.body' => ['nullable', 'string', 'max:20000'],
            'context.compose.intent' => ['nullable', 'string', 'max:80'],
            'context.template' => ['sometimes', 'array'],
            'context.template.uuid' => ['nullable', 'string', 'max:80'],
            'context.template.name' => ['nullable', 'string', 'max:255'],
            'context.template.subject' => ['nullable', 'string', 'max:255'],
            'context.template.body' => ['nullable', 'string', 'max:20000'],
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

        $composeAssist = $this->composeAssist($user, $validated['context'] ?? [], $scanner);

        if (is_string($composeAssist)) {
            $this->audit($audit, $user, $request, true, $composeAssist, $characters, count($turns), null, null);

            return response()->json([
                'message' => 'Remove passwords, keys, or government identifiers before sending.',
            ], 422);
        }

        $searches = $history->remember($user, $latest['content']);
        $page = $validated['context']['page'] ?? null;
        $leadContext = LeadAssistantContext::forPage($user, $page) ?? LeadAssistantContext::forComposeRecipient($user, $page);
        $created = $composeAssist === null
            ? app(EmailTemplateCreateCommand::class)->match($user, $latest['content'], is_string($page) ? $page : null)
            : null;

        if ($created !== null) {
            $this->audit($audit, $user, $request, false, null, $characters, count($turns), null, null, 'create_template');

            return response()->json([
                'reply' => $created['reply'],
                'template' => $created['template'],
                'saved' => $created['saved'],
                'open' => $created['open'],
                'searches' => $searches,
            ]);
        }

        $compose = $composeAssist === null
            ? app(EmailComposeCommand::class)->match($user, $latest['content'], $leadContext)
            : null;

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
            $result = $assistant->reply($turns, $leadContext?->prompt(), $composeAssist);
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

        $payload = ['reply' => $result['reply'], 'searches' => $searches];
        $email = $composeAssist === null ? null : $this->emailDraft($result['reply']);

        if ($email !== null) {
            $payload['email'] = $email;
            $payload['reply'] = 'Draft ready. Review it, then insert it into Compose or copy it. Nothing was sent.';
        }

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{to: string, subject: string, body: string, template_name: string, template_subject: string, template_body: string, intent: string}|string|null
     */
    private function composeAssist(User $user, array $context, AiSecretScanner $scanner): array|string|null
    {
        $compose = is_array($context['compose'] ?? null) ? $context['compose'] : null;

        if ($compose === null || ! $user->hasPermission('view-mailbox')) {
            return null;
        }

        $template = $this->composeTemplate($user, is_array($context['template'] ?? null) ? $context['template'] : []);
        $assist = [
            'to' => trim((string) ($compose['to'] ?? '')),
            'subject' => trim((string) ($compose['subject'] ?? '')),
            'body' => trim((string) ($compose['body'] ?? '')),
            'template_name' => $template['name'],
            'template_subject' => $template['subject'],
            'template_body' => $template['body'],
            'intent' => trim((string) ($compose['intent'] ?? '')),
        ];

        foreach ([$assist['to'], $assist['subject'], $assist['body'], $assist['template_subject'], $assist['template_body']] as $text) {
            $rule = $scanner->detect($text);

            if ($rule !== null) {
                return $rule;
            }
        }

        return $assist;
    }

    /**
     * @param  array<string, mixed>  $template
     * @return array{name: string, subject: string, body: string}
     */
    private function composeTemplate(User $user, array $template): array
    {
        $uuid = trim((string) ($template['uuid'] ?? ''));

        if ($uuid !== '' && ! str_starts_with($uuid, 'built-in-')) {
            $saved = EmailTemplate::query()->availableTo($user)->where('uuid', $uuid)->first();

            if ($saved instanceof EmailTemplate) {
                $rendered = app(EmailTemplateRenderer::class)->availableFor($user, [], $uuid);
                $match = collect($rendered)->firstWhere('uuid', $uuid);

                return [
                    'name' => $saved->name,
                    'subject' => is_array($match) ? (string) ($match['subject'] ?? $saved->subject) : $saved->subject,
                    'body' => is_array($match) ? (string) ($match['body'] ?? $saved->body) : $saved->body,
                ];
            }
        }

        if (str_starts_with($uuid, 'built-in-')) {
            return [
                'name' => trim((string) ($template['name'] ?? 'Built-in template')),
                'subject' => trim((string) ($template['subject'] ?? '')),
                'body' => trim((string) ($template['body'] ?? '')),
            ];
        }

        return ['name' => '', 'subject' => '', 'body' => ''];
    }

    /**
     * @return array{subject: string, body: string}|null
     */
    private function emailDraft(string $reply): ?array
    {
        if (preg_match('/^SUBJECT:\s*(.+)$/mi', $reply, $subject) !== 1) {
            return null;
        }

        if (preg_match('/^BODY:\s*(.*)$/mis', $reply, $body) !== 1) {
            return null;
        }

        $draftSubject = trim($subject[1]);
        $draftBody = trim($body[1]);

        if ($draftSubject === '' || $draftBody === '') {
            return null;
        }

        return [
            'subject' => mb_substr($draftSubject, 0, 255),
            'body' => mb_substr($draftBody, 0, 20000),
        ];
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
