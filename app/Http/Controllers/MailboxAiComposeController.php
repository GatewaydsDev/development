<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MailboxComposeAssistant;
use App\Services\UserActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailboxAiComposeController extends Controller
{
    public function store(Request $request, MailboxComposeAssistant $assistant, UserActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $user = $user->fresh() ?? $user;

        $validated = $request->validate([
            'instruction' => ['nullable', 'string', 'max:1000'],
            'chip' => ['nullable', 'string', 'max:40'],
            'to' => ['nullable', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:50000'],
            'template_uuid' => ['nullable', 'string', 'max:80'],
            'company_uuid' => ['nullable', 'string', 'max:80'],
            'company_source' => ['nullable', 'string', 'in:company,contact'],
            'record_uuid' => ['nullable', 'string', 'max:80'],
            'record_table' => ['nullable', 'string', 'max:40'],
            'record_source' => ['nullable', 'string', 'max:40'],
            'known_values' => ['nullable', 'array'],
            'known_values.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $draft = $assistant->draft($user, $validated);

        $audit->log(
            user: $user,
            eventType: 'mailbox',
            action: 'drafted mailbox compose',
            description: 'Drafted a new mailbox email with the AI assistant.',
            request: $request,
            metadata: [
                'chip' => $validated['chip'] ?? null,
                'template' => $validated['template_uuid'] ?? null,
                'fallback' => (bool) ($draft['fallback'] ?? false),
            ],
            pageName: 'Email',
        );

        return response()->json($draft);
    }
}
