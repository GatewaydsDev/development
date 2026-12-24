<?php

namespace App\Http\Controllers;

use App\Exceptions\AiDraftException;
use App\Services\AiAssistantService;
use App\Support\AiSecretScanner;
use App\Support\PublicHelpKnowledge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class PublicHelpController extends Controller
{
    public function store(
        Request $request,
        AiAssistantService $assistant,
        AiSecretScanner $scanner,
        PublicHelpKnowledge $knowledge,
    ): JsonResponse {
        $bucket = 'public-help:ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($bucket, 12)) {
            return response()->json([
                'message' => 'Too many help questions. Try again in a minute.',
            ], 429);
        }

        RateLimiter::hit($bucket, 60);

        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:6'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:800'],
            'language' => ['nullable', 'string', 'in:en,es'],
            'page' => ['nullable', 'string', 'max:300'],
        ]);

        $language = ($validated['language'] ?? 'en') === 'es' ? 'es' : 'en';
        $turns = array_map(fn (array $message): array => [
            'role' => $message['role'],
            'content' => trim($message['content']),
        ], $validated['messages']);
        $latest = $turns[array_key_last($turns)];

        if ($latest['role'] !== 'user' || $latest['content'] === '') {
            return response()->json(['message' => 'Send a website question.'], 422);
        }

        foreach ($turns as $turn) {
            if ($scanner->detect($turn['content']) !== null) {
                return response()->json([
                    'message' => $language === 'es'
                        ? 'Quita contraseñas, claves o identificadores oficiales antes de enviar.'
                        : 'Remove passwords, keys, or government identifiers before sending.',
                ], 422);
            }
        }

        if ($knowledge->looksLikeJailbreak($latest['content'])) {
            return response()->json(['reply' => $knowledge->refusal($language)]);
        }

        try {
            $result = $assistant->reply(
                $turns,
                null,
                null,
                $knowledge->instructions($language, $validated['page'] ?? null),
            );

            return response()->json([
                'reply' => $knowledge->withLinks($result['reply'], $language),
            ]);
        } catch (AiDraftException) {
            $fallback = $knowledge->fallbackReply($latest['content'], $language);

            return response()->json([
                'reply' => $fallback ?? $knowledge->unavailable($language),
            ]);
        }
    }
}
