<?php

namespace App\Http\Controllers;

use App\Exceptions\MicrosoftGraphException;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\MailboxReplyWatch;
use App\Models\User;
use App\Services\MailboxReplyAssistant;
use App\Services\MailboxReplyWatcher;
use App\Services\UserActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailboxReplyWatchController extends Controller
{
    public function poll(Request $request, MailboxReplyWatcher $watcher, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $result = $watcher->poll($user);

        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: 'polled reply watcher',
            description: 'Checked the signed-in mailbox for reply drafts.',
            request: $request,
            metadata: [
                'user_id' => $user->id,
                'items' => count($result['items']),
                'reconnect' => $result['reconnect'],
            ],
            pageName: 'Email',
        );

        return response()->json($result);
    }

    public function approve(Request $request, MailboxReplyWatcher $watcher, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
            'to' => ['required', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'acknowledge_flags' => ['sometimes', 'boolean'],
        ]);
        $watch = $watcher->watchFor($user, $validated['id']);

        if ($watch->status === MailboxReplyWatch::PENDING_TEMPLATE || is_array($watch->proposed_template)) {
            return response()->json(['message' => 'Save and approve the new template before sending this reply.'], 422);
        }

        try {
            $assistant->approve($user, $validated);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $watch->status = MailboxReplyWatch::SENT;
        $watch->approved_at = now();
        $watch->sent_message_id = $watch->message_id;
        $watch->card = [
            ...(is_array($watch->card) ? $watch->card : []),
            'to' => $validated['to'],
            'cc' => $validated['cc'] ?? '',
            'subject' => $validated['subject'],
            'body' => $validated['body'],
        ];
        $watch->save();

        $this->auditDecision($audit, $user, $request, $watch, 'approved reply watcher send', 'Sent an approved mailbox reply.');

        return response()->json(['message' => 'The reply was sent.']);
    }

    public function saveDraft(Request $request, MailboxReplyWatcher $watcher, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
            'to' => ['nullable', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
        ]);
        $watch = $watcher->watchFor($user, $validated['id']);

        try {
            $draftId = $assistant->saveDraft($user, $validated);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $card = is_array($watch->card) ? $watch->card : [];
        $watcher->rememberCard($watch, [
            ...$card,
            'to' => $validated['to'] ?? '',
            'cc' => $validated['cc'] ?? '',
            'subject' => $validated['subject'] ?? '',
            'body' => $validated['body'] ?? '',
            'draft_id' => $draftId,
        ], MailboxReplyWatch::DRAFTED);

        $this->auditDecision($audit, $user, $request, $watch, 'saved reply watcher draft', 'Saved a mailbox reply draft.');

        return response()->json(['message' => 'The reply was saved as a draft.']);
    }

    public function saveTemplate(Request $request, MailboxReplyWatcher $watcher, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:50000'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);
        $watch = $watcher->watchFor($user, $validated['id']);

        try {
            $template = $assistant->saveTemplate($user, $validated);
            $card = $assistant->fillFromTemplate($user, $template, is_array($watch->card) ? $watch->card : []);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $watch->template_id = $template->id;
        $watcher->rememberCard($watch, $card, MailboxReplyWatch::PENDING_APPROVAL);

        $this->auditDecision($audit, $user, $request, $watch, 'approved reply watcher template', 'Saved and approved a mailbox reply template.');

        return response()->json([
            'message' => 'The template was saved. Review the reply, then approve it to send.',
            'item' => $card,
            'template' => [
                'id' => $template->id,
                'uuid' => $template->uuid,
                'name' => $template->name,
            ],
        ]);
    }

    public function applyTemplate(Request $request, MailboxReplyWatcher $watcher, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
            'template_id' => ['required', 'integer'],
        ]);
        $watch = $watcher->watchFor($user, $validated['id']);
        $template = EmailTemplate::query()->availableTo($user)->whereKey($validated['template_id'])->first();

        if (! $template instanceof EmailTemplate) {
            return response()->json(['message' => 'That template is not available.'], 422);
        }

        try {
            $card = $assistant->fillFromTemplate($user, $template, is_array($watch->card) ? $watch->card : []);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $watch->template_id = $template->id;
        $watcher->rememberCard($watch, $card, MailboxReplyWatch::PENDING_APPROVAL);
        $this->auditDecision($audit, $user, $request, $watch, 'applied reply watcher template', 'Applied an approved mailbox reply template.');

        return response()->json([
            'message' => 'The template was applied. Review the reply before sending.',
            'item' => $card,
        ]);
    }

    public function skip(Request $request, MailboxReplyWatcher $watcher, UserActivityLogger $audit): JsonResponse
    {
        return $this->decide($request, $watcher, $audit, MailboxReplyWatch::SKIPPED, 'skipped reply watcher item', 'Skipped a mailbox reply.');
    }

    public function snooze(Request $request, MailboxReplyWatcher $watcher, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
        ]);
        $watch = $watcher->watchFor($user, $validated['id']);
        $watch->status = MailboxReplyWatch::SNOOZED;
        $watch->snoozed_until = now()->addHours(4);
        $watch->save();
        $this->auditDecision($audit, $user, $request, $watch, 'snoozed reply watcher item', 'Snoozed a mailbox reply.');

        return response()->json(['message' => 'The reply was snoozed.']);
    }

    public function block(Request $request, MailboxReplyWatcher $watcher, UserActivityLogger $audit): JsonResponse
    {
        return $this->decide($request, $watcher, $audit, MailboxReplyWatch::BLOCKED, 'blocked reply watcher item', 'Marked a mailbox message as blocked.');
    }

    private function decide(
        Request $request,
        MailboxReplyWatcher $watcher,
        UserActivityLogger $audit,
        string $status,
        string $action,
        string $description,
    ): JsonResponse {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
        ]);
        $watch = $watcher->watchFor($user, $validated['id']);
        $watch->status = $status;
        $watch->save();
        $this->auditDecision($audit, $user, $request, $watch, $action, $description);

        return response()->json(['message' => $description]);
    }

    private function auditDecision(
        UserActivityLogger $audit,
        User $user,
        Request $request,
        MailboxReplyWatch $watch,
        string $action,
        string $description,
    ): void {
        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: $action,
            description: $description,
            request: $request,
            metadata: [
                'user_id' => $user->id,
                'message_id' => $watch->message_id,
                'template_id' => $watch->template_id,
                'approved_at' => $watch->approved_at?->toIso8601String(),
                'sent_message_id' => $watch->sent_message_id,
            ],
            pageName: 'Email',
        );
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user->fresh() ?? $user;
    }
}
