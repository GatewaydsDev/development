<?php

namespace App\Http\Controllers;

use App\Exceptions\MicrosoftGraphException;
use App\Models\User;
use App\Services\MailboxReplyAssistant;
use App\Services\UserActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailboxReplyAssistController extends Controller
{
    public function check(Request $request, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $result = $assistant->scan($user);

        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: 'checked inbox replies',
            description: 'Checked unread mail for reply drafts.',
            request: $request,
            metadata: ['cards' => count($result['cards'])],
            pageName: 'Email',
        );

        return response()->json($result);
    }

    public function approve(Request $request, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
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

        try {
            $assistant->approve($user, $validated);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: 'approved inbox reply',
            description: 'Sent an approved mailbox reply.',
            request: $request,
            metadata: ['message' => $validated['id']],
            pageName: 'Email',
        );

        return response()->json(['message' => 'The reply was sent.']);
    }

    public function saveTemplate(Request $request, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:500'],
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:50000'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $template = $assistant->saveTemplate($user, $validated);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: 'saved reply template',
            description: 'Saved a mailbox reply template after approval.',
            request: $request,
            metadata: ['template' => $template->uuid],
            pageName: 'Email',
        );

        return response()->json([
            'message' => 'The template was saved. Review the reply, then approve it to send.',
            'template' => [
                'uuid' => $template->uuid,
                'name' => $template->name,
            ],
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user->fresh() ?? $user;
    }
}
