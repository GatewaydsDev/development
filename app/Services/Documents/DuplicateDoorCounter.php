<?php

namespace App\Services\Documents;

use App\Models\TakeoffExtractedItem;
use Illuminate\Support\Facades\DB;

class DuplicateDoorCounter
{
    /**
     * One explicit door number is one count. A later copy points at the first row.
     * A door already saved on the takeoff is not counted again.
     *
     * @param  list<string>  $existingTags
     */
    public function apply(int $runId, array $existingTags): void
    {
        $taken = [];

        foreach ($existingTags as $tag) {
            $key = $this->key($tag);

            if ($key !== '') {
                $taken[$key] = true;
            }
        }

        $items = TakeoffExtractedItem::query()
            ->where('analysis_run_id', $runId)
            ->orderBy('page_number')
            ->orderBy('id')
            ->get();

        $groups = [];

        foreach ($items as $item) {
            $key = $this->key($item->door_number) ?: $this->key($item->asset_id);

            if ($key === '') {
                $item->forceFill(['counted' => false])->save();

                continue;
            }

            $groups[$key][] = $item;
        }

        DB::transaction(function () use ($groups, $taken): void {
            foreach ($groups as $key => $rows) {
                usort($rows, function (TakeoffExtractedItem $left, TakeoffExtractedItem $right): int {
                    $score = $this->score($right) <=> $this->score($left);

                    return $score !== 0 ? $score : $left->id <=> $right->id;
                });

                /** @var TakeoffExtractedItem $winner */
                $winner = $rows[0];
                $already = isset($taken[$key]);
                $winner->forceFill([
                    'counted' => ! $already && $this->explicitIdentity($winner),
                    'duplicate_of_id' => null,
                    'verification_status' => $already || $winner->verification_status === 'needs_review' ? 'needs_review' : $winner->verification_status,
                    'comments' => $already
                        ? trim(($winner->comments ? $winner->comments.' ' : '').'Already counted on this takeoff.')
                        : $winner->comments,
                ])->save();

                foreach (array_slice($rows, 1) as $copy) {
                    $copy->forceFill([
                        'counted' => false,
                        'duplicate_of_id' => $winner->id,
                        'verification_status' => 'needs_review',
                    ])->save();
                }
            }
        });
    }

    private function explicitIdentity(TakeoffExtractedItem $item): bool
    {
        $origins = $item->field_origins ?? [];

        return in_array($origins['door_number'] ?? null, ['explicit', 'verified'], true)
            || in_array($origins['asset_id'] ?? null, ['explicit', 'verified'], true);
    }

    private function score(TakeoffExtractedItem $item): int
    {
        $score = 0;

        foreach ($item->field_origins ?? [] as $origin) {
            if ($origin === 'explicit') {
                $score++;
            }
        }

        return $score;
    }

    private function key(?string $value): string
    {
        $value = strtoupper(trim((string) $value));

        return (string) preg_replace('/[^A-Z0-9]/', '', $value);
    }
}
