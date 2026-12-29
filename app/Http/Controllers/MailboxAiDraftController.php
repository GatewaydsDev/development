<?php

namespace App\Http\Controllers;

use App\Exceptions\MicrosoftGraphException;
use App\Models\User;
use App\Services\MailboxReplyAssistant;
use App\Services\UserActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailboxAiDraftController extends Controller
{
    public function store(Request $request, MailboxReplyAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $user = $user->fresh() ?? $user;

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:500'],
            'mode' => ['nullable', 'in:reply,reply_all,forward,ai_mode'],
            'instruction' => ['nullable', 'string', 'max:500'],
            'template_uuid' => ['nullable', 'string', 'max:80'],
            'folder' => ['nullable', 'in:inbox,drafts,sent,archive'],
            'status' => ['nullable', 'in:all,unread,read'],
        ]);

        try {
            $draft = $assistant->draftForMessage($user, $validated['message'], $validated);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: 'drafted mailbox reply',
            description: 'Drafted a mailbox reply with the AI assistant.',
            request: $request,
            metadata: [
                'message' => $validated['message'],
                'mode' => $validated['mode'] ?? 'reply_all',
                'template' => $draft['template_uuid'] ?? null,
                'fallback' => (bool) ($draft['fallback'] ?? false),
            ],
            pageName: 'Email',
        );

        return response()->json($draft);
    }
}
