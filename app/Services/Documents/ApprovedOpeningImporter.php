<?php

namespace App\Services\Documents;

use App\Models\OpeningCategory;
use App\Models\Takeoff;
use App\Models\User;
use App\Support\ProjectControlTakeoff;
use App\Support\TakeoffSpecFields;
use Illuminate\Support\Facades\DB;

class ApprovedOpeningImporter
{
    public function __construct(private readonly AnalysisDashboard $dashboard) {}

    /**
     * Replace the takeoff openings with the approved door-schedule rows.
     *
     * @return array{created: int, removed: int, created_tags: list<string>}
     */
    public function add(Takeoff $takeoff, User $user): array
    {
        $doors = [];
        $seen = [];

        foreach ($this->dashboard->present($takeoff)['doors'] as $door) {
            if (($door['verification_status'] ?? null) !== 'verified') {
                continue;
            }

            $tag = trim((string) ($door['door_number'] ?? ''));
            $key = $this->key($tag);

            if ($tag === '' || $key === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $door['door_number'] = $tag;
            $doors[] = $door;
        }

        if ($doors === []) {
            return ['created' => 0, 'removed' => 0, 'created_tags' => []];
        }

        return DB::transaction(function () use ($takeoff, $user, $doors): array {
            $removed = $takeoff->openings()->count();
            $takeoff->openings()->orderBy('id')->get()->each(fn ($opening) => $opening->delete());
            $createdTags = [];
            $sort = 0;

            foreach ($doors as $door) {
                $sort++;
                $tag = (string) $door['door_number'];
                $width = $this->inches($door['opening_width'] ?? null) ?? $this->inches($door['active_leaf_width'] ?? null);
                $height = $this->inches($door['height'] ?? null);
                $opening = $takeoff->openings()->create([
                    'tag' => $tag,
                    'is_bulk' => false,
                    'counted_tag' => false,
                    'opening_type' => $this->openingType($door),
                    'quantity' => 1,
                    'product_category' => OpeningCategory::remember(isset($door['door_material']) ? (string) $door['door_material'] : null),
                    'width' => $width,
                    'height' => $height,
                    'dimension_unit' => 'in',
                    'scheduled_thickness' => $this->text($door['thickness'] ?? null),
                    'frame_type' => $this->text($door['frame_type'] ?? null),
                    'hardware_set' => $this->text($door['hardware_set'] ?? null),
                    'manufacturer' => $this->text($door['manufacturer'] ?? null),
                    'door_threshold' => $this->text($door['threshold'] ?? null),
                    'fire_requirement' => $this->text($door['fire_rating'] ?? null),
                    'notes' => $this->notes($door),
                    'assumptions' => 'Added from the approved door schedule.',
                    'scope' => 'both',
                    'disposition' => 'active',
                    'verification_status' => 'recorded',
                    'needs_review' => false,
                    'requirement_document_id' => $door['document_id'] ?? null,
                    'requirement_page' => $door['page'] ?? null,
                    'requirement_section' => $this->text($door['specification_section'] ?? null),
                    'sort_order' => $sort,
                ]);
                $opening->references()->create([
                    'document_id' => $door['document_id'] ?? null,
                    'page' => $door['page'] ?? null,
                    'section' => $this->text($door['specification_section'] ?? null),
                    'note' => 'Approved on the door schedule.',
                ]);
                $createdTags[] = $tag;
            }

            TakeoffSpecFields::sync($takeoff);
            app(ProjectControlTakeoff::class)->connectTakeoff($takeoff->fresh() ?? $takeoff);
            $createdCount = count($createdTags);
            $takeoff->record(
                $user,
                'openings.added-from-analysis',
                'Removed '.$removed.' existing '.($removed === 1 ? 'opening' : 'openings').' and added '.$createdCount.' approved schedule '.($createdCount === 1 ? 'opening' : 'openings').'.',
            );

            return [
                'created' => $createdCount,
                'removed' => $removed,
                'created_tags' => $createdTags,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $door
     */
    private function notes(array $door): ?string
    {
        $lines = array_values(array_filter([
            $this->text($door['comments'] ?? null),
            $this->labeled('Asset ID', $door['asset_id'] ?? null),
            $this->labeled('Door type', $door['door_type'] ?? null),
            $this->labeled('Frame material', $door['frame_material'] ?? null),
            $this->labeled('Frame profile', $door['frame_profile'] ?? null),
            $this->labeled('Head', $door['head_detail'] ?? null),
            $this->labeled('Jamb', $door['jamb_detail'] ?? null),
        ]));

        return $lines === [] ? null : implode("\n", $lines);
    }

    private function labeled(string $label, mixed $value): ?string
    {
        $text = $this->text($value);

        return $text === null ? null : $label.': '.$text;
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    /**
     * @param  array<string, mixed>  $door
     */
    private function openingType(array $door): string
    {
        $type = strtolower(trim((string) ($door['door_type'] ?? '')));
        $assembly = strtolower(trim((string) ($door['assembly'] ?? '')));
        $tag = strtoupper(trim((string) ($door['door_number'] ?? '')));

        if ($assembly === 'window' || in_array($type, ['window', 'windows'], true) || preg_match('/^(?:WIN|W)[-.]?\d/', $tag) === 1) {
            return 'window';
        }

        return 'door';
    }

    private function key(mixed $value): string
    {
        $value = strtoupper(trim((string) $value));

        return (string) preg_replace('/[^A-Z0-9]/', '', $value);
    }

    private function inches(mixed $value): ?string
    {
        $text = str_replace(['′', '″'], ["'", '"'], trim((string) ($value ?? '')));

        if ($text === '' || preg_match_all("/(\\d+)\\s*'\\s*-?\\s*(\\d+)?/", $text, $matches, PREG_SET_ORDER) < 1) {
            return null;
        }

        $total = 0;

        foreach ($matches as $match) {
            $total += ((int) $match[1] * 12) + (int) ($match[2] ?? 0);
        }

        return number_format($total, 3, '.', '');
    }
}
