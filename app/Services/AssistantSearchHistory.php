<?php

namespace App\Services;

use App\Models\AssistantSearch;
use App\Models\User;

class AssistantSearchHistory
{
    public const LIMIT = 8;

    /**
     * @return list<string>
     */
    public function remember(User $user, string $phrase): array
    {
        $phrase = $this->phrase($phrase);

        if ($phrase === null) {
            return $this->recent($user);
        }

        $search = AssistantSearch::query()->firstOrNew([
            'user_id' => $user->id,
            'normalized' => mb_strtolower($phrase),
        ]);
        $search->phrase = $phrase;
        $search->last_used_at = now();
        $search->save();

        $extra = AssistantSearch::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->slice(self::LIMIT)
            ->values();

        if ($extra->isNotEmpty()) {
            AssistantSearch::query()->whereIn('id', $extra)->delete();
        }

        return $this->recent($user);
    }

    /**
     * @return list<string>
     */
    public function recent(User $user): array
    {
        return AssistantSearch::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->pluck('phrase')
            ->map(fn (mixed $phrase): string => (string) $phrase)
            ->values()
            ->all();
    }

    private function phrase(string $phrase): ?string
    {
        $phrase = trim((string) preg_replace('/\s+/u', ' ', $phrase));
        $phrase = mb_substr($phrase, 0, 160);

        return mb_strlen($phrase) < 2 ? null : $phrase;
    }
}
