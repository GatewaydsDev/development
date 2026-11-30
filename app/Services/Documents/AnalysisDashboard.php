<?php

namespace App\Services\Documents;

use App\Models\Project;
use App\Models\ProjectBidDate;
use App\Models\ProjectControl;
use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffCrossReference;
use App\Models\TakeoffDocument;
use App\Models\TakeoffExtractedItem;

class AnalysisDashboard
{
    public function __construct(
        private readonly DoorScheduleInventory $inventory,
        private readonly DrawingCrossReference $crossReference,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(Takeoff $takeoff): array
    {
        $takeoff->loadMissing(['project.clientCompany', 'project.contractors', 'project.contactCompanies', 'project.bidDates', 'documents']);
        $project = $takeoff->project;
        $documents = [];
        $sheets = [];
        $rows = [];
        $notes = [];
        $waiting = 0;
        $failed = 0;
        $analyzed = 0;

        foreach ($takeoff->documents as $document) {
            $latest = TakeoffAnalysisRun::query()
                ->where('takeoff_document_id', $document->id)
                ->latest('id')
                ->first();
            $completed = TakeoffAnalysisRun::query()
                ->where('takeoff_document_id', $document->id)
                ->where('status', 'completed')
                ->latest('id')
                ->first();

            if ($latest !== null && in_array($latest->status, ['queued', 'running'], true)) {
                $waiting++;
                $notes[] = $document->original_filename.' is still being read.';
            }

            if ($latest !== null && $latest->status === 'failed') {
                $failed++;
                $notes[] = $document->original_filename.' stopped. '.($latest->error ?: 'The read did not finish.');
            }

            $documents[] = [
                'id' => $document->id,
                'filename' => $document->original_filename,
                'download_url' => route('admin.takeoffs.documents.show', ['takeoff' => $takeoff, 'document' => $document]),
                'page_count' => $document->page_count,
                'uploaded_at' => $document->created_at?->format('m/d/Y'),
                'status' => $latest->status ?? 'not_analyzed',
            ];

            if ($completed === null) {
                continue;
            }

            $analyzed++;
            $completed->load(['pages', 'items']);
            $sameRun = $completed->items->pluck('id')->all();

            foreach ($completed->pages as $page) {
                $sheets[] = [
                    'document_id' => $document->id,
                    'document' => $document->original_filename,
                    'page' => $page->page_number,
                    'drawing_number' => $page->drawing_number,
                    'sheet_title' => $page->sheet_title,
                    'revision' => $page->revision_label,
                    'kinds' => $page->kinds ?? [],
                ];

                if (filled($page->review_note)) {
                    $notes[] = $document->original_filename.' page '.$page->page_number.': '.$page->review_note;
                }
            }

            foreach ($completed->items as $item) {
                if (! filled($item->door_number) && ! filled($item->asset_id)) {
                    continue;
                }

                if ($item->duplicate_of_id !== null && in_array((int) $item->duplicate_of_id, $sameRun, true)) {
                    continue;
                }

                $page = $completed->pages->firstWhere('page_number', $item->page_number);
                $roles = $this->crossReference->pageRoles([
                    'filename' => $document->original_filename,
                    'document_type' => $document->document_type,
                ], [
                    'sheet_title' => $page?->sheet_title,
                    'drawing_number' => $page?->drawing_number ?: $item->drawing_number,
                    'kinds' => $page?->kinds ?? [],
                ]);
                $role = in_array('door_schedule', $roles, true) || (! in_array('floor_plan', $roles, true) && (filled($item->door_number) || filled($item->asset_id)))
                    ? 'door_schedule'
                    : $this->primaryRole($roles);
                $locked = ($item->field_origins['assembly'] ?? null) === 'verified' ? $item->assembly : null;
                $classified = $this->inventory->classify($item->toArray(), $locked);
                $rows[] = $this->row($document, $item, $classified, $role);
            }
        }

        $schedule = array_values(array_filter($rows, fn (array $row): bool => $row['role'] === 'door_schedule'));
        $summary = $this->inventory->summarize(array_map(fn (array $row): array => [...$row, 'counted' => true, 'page_number' => $row['page']], $schedule));
        $reference = TakeoffCrossReference::query()
            ->where('takeoff_id', $takeoff->id)
            ->latest('id')
            ->with('discrepancies')
            ->first();
        $discrepancies = $reference?->discrepancies->map(fn ($row): array => [
            'id' => $row->id,
            'uuid' => $row->uuid,
            'door_number' => $row->door_number,
            'check' => DrawingCrossReference::CHECKS[$row->check] ?? $row->check,
            'kind' => $row->kind,
            'drawing_reference' => $row->drawing_reference,
            'page' => $row->page_number,
            'document_id' => $row->document_a_id ?: $row->document_b_id,
            'source_a' => $row->source_a,
            'source_b' => $row->source_b,
            'description' => $row->description,
            'severity' => $row->severity,
            'recommended_action' => $row->recommended_action,
            'verification_status' => $row->verification_status,
            'resolution_status' => $row->resolution_status,
        ])->values()->all() ?? [];

        if ($reference === null && $analyzed > 0) {
            $notes[] = 'The drawings have not been cross-checked.';
        }

        $overview = $this->overview($project, $takeoff, count($documents), count($sheets), $analyzed, $waiting, $failed);

        return [
            'overview' => $overview,
            'documents' => $documents,
            'sheets' => $sheets,
            'doors' => $schedule,
            'quantity' => $summary,
            'materials' => $summary['material_groups'],
            'fire' => $this->group($schedule, 'fire_rating', 'Not shown'),
            'hardware' => $this->group($schedule, 'hardware_set', 'Not shown'),
            'specialty' => $this->specialty($schedule, $summary),
            'specifications' => $this->group($schedule, 'specification_section', 'Not shown'),
            'details' => $this->details($schedule),
            'missing' => array_values(array_filter($schedule, fn (array $row): bool => $row['missing_fields'] !== [])),
            'discrepancies' => $discrepancies,
            'manufacturers' => $summary['manufacturer_groups'],
            'rfq' => array_values(array_filter($discrepancies, fn (array $row): bool => $row['kind'] === 'unclear_manufacturer')),
            'notes' => array_values(array_unique($notes)),
            'summary_text' => $this->summaryText($overview, $summary, count($discrepancies), count($schedule)),
        ];
    }

    /**
     * @param  array<string, mixed>  $classified
     * @return array<string, mixed>
     */
    private function row(TakeoffDocument $document, TakeoffExtractedItem $item, array $classified, ?string $role): array
    {
        return [
            'id' => $item->id,
            'uuid' => $item->uuid,
            'document_id' => $document->id,
            'document' => $document->original_filename,
            'page' => $item->page_number,
            'drawing_number' => $item->drawing_number,
            'schedule_row' => $item->schedule_row,
            'door_number' => $classified['door_number'] ?? $item->door_number,
            'asset_id' => $classified['asset_id'] ?? $item->asset_id,
            'door_type' => $classified['door_type'] ?? null,
            'frame_type' => $classified['frame_type'] ?? null,
            'frame_material' => $classified['frame_material'] ?? null,
            'frame_profile' => $classified['frame_profile'] ?? null,
            'door_material' => $classified['door_material'] ?? null,
            'opening_width' => $classified['opening_width'] ?? null,
            'active_leaf_width' => $classified['active_leaf_width'] ?? null,
            'inactive_leaf_width' => $classified['inactive_leaf_width'] ?? null,
            'height' => $classified['height'] ?? null,
            'thickness' => $classified['thickness'] ?? null,
            'fire_rating' => $classified['fire_rating'] ?? null,
            'head_detail' => $classified['head_detail'] ?? null,
            'jamb_detail' => $classified['jamb_detail'] ?? null,
            'hardware_set' => $classified['hardware_set'] ?? null,
            'threshold' => $classified['threshold'] ?? null,
            'specification_section' => $classified['specification_section'] ?? null,
            'manufacturer' => $classified['manufacturer'] ?? null,
            'comments' => $classified['comments'] ?? null,
            'assembly' => $classified['assembly'] ?? null,
            'leaf_count' => $classified['leaf_count'] ?? null,
            'specialty' => $classified['specialty'] ?? $item->specialty ?? [],
            'detail_references' => $classified['detail_references'] ?? $item->detail_references ?? [],
            'missing_fields' => $classified['missing_fields'] ?? [],
            'source_text' => $item->source_text,
            'confidence' => $item->confidence,
            'verification_status' => $item->verification_status,
            'role' => $role,
            'counted' => (bool) ($classified['counted'] ?? $item->counted),
        ];
    }

    /**
     * @param  list<string>  $roles
     */
    private function primaryRole(array $roles): ?string
    {
        foreach (['addendum', 'hardware_schedule', 'door_schedule', 'specification', 'door_frame_detail', 'floor_plan'] as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(?Project $project, Takeoff $takeoff, int $documents, int $sheets, int $analyzed, int $waiting, int $failed): array
    {
        $control = $project ? ProjectControl::query()->where('project_id', $project->id)->latest('id')->first() : null;
        $address = collect([
            $project?->site_address_line_1,
            $project?->site_address_line_2,
            $project?->site_city,
            $project?->site_state,
            $project?->site_postal_code,
        ])->filter()->implode(', ');
        $bid = $control?->bid_due_date?->format('m/d/Y')
            ?: $project?->bidDates?->first(fn (ProjectBidDate $date): bool => $date->bid_date !== null)?->bid_date?->format('m/d/Y');

        return [
            'project_name' => $project?->name ?: $takeoff->title,
            'project_number' => $project?->project_number,
            'takeoff' => $takeoff->title,
            'customer' => $control?->customer ?: $project?->clientCompany?->name ?: 'Not shown',
            'location' => $control?->location ?: ($address !== '' ? $address : 'Not shown'),
            'architect' => $this->architect($project),
            'issue_date' => $this->issueDate($takeoff),
            'bid_due_date' => $bid ?: 'Not shown',
            'documents' => $documents,
            'sheets' => $sheets,
            'analyzed_documents' => $analyzed,
            'status' => $this->status($documents, $analyzed, $waiting, $failed),
        ];
    }

    private function architect(?Project $project): string
    {
        if ($project === null) {
            return 'Not shown';
        }

        foreach ($project->contractors as $contractor) {
            if (str_contains(strtolower($contractor->name.' '.$contractor->role), 'architect')) {
                return $contractor->name;
            }
        }

        foreach ($project->contactCompanies as $company) {
            if (str_contains(strtolower($company->name), 'architect')) {
                return $company->name;
            }
        }

        return 'Not shown';
    }

    private function issueDate(Takeoff $takeoff): string
    {
        $latest = null;

        foreach ($takeoff->documents as $document) {
            if ($document->created_at !== null && ($latest === null || $document->created_at->gt($latest))) {
                $latest = $document->created_at;
            }
        }

        return $latest?->format('m/d/Y') ?: 'Not shown';
    }

    private function status(int $documents, int $analyzed, int $waiting, int $failed): string
    {
        if ($waiting > 0) {
            return 'Reading';
        }

        if ($documents === 0) {
            return 'No drawings';
        }

        if ($analyzed === 0 && $failed > 0) {
            return 'Stopped';
        }

        if ($analyzed === 0) {
            return 'Not analyzed';
        }

        if ($analyzed < $documents) {
            return 'Partial';
        }

        return 'Ready';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{label: string, openings: int, rows: list<array<string, mixed>>}>
     */
    private function group(array $rows, string $field, string $empty): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $label = filled($row[$field] ?? null) ? (string) $row[$field] : $empty;
            $groups[$label] ??= ['label' => $label, 'openings' => 0, 'rows' => []];
            $groups[$label]['openings']++;
            $groups[$label]['rows'][] = $row;
        }

        return array_values($groups);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function specialty(array $rows, array $summary): array
    {
        $listed = array_values(array_filter($rows, function (array $row): bool {
            return $row['assembly'] === 'coiling'
                || ($row['specialty'] ?? []) !== []
                || preg_match('/blast|watertight|flood|acoustic|security|stainless|aluminum/i', implode(' ', array_filter([$row['door_type'] ?? null, $row['door_material'] ?? null, $row['comments'] ?? null]))) === 1;
        }));

        return [
            'stainless_steel' => $summary['stainless_steel'],
            'hollow_metal' => $summary['hollow_metal'],
            'aluminum' => $summary['aluminum'],
            'blast' => $summary['blast'],
            'watertight' => $summary['watertight'],
            'fire_rated' => $summary['fire_rated'],
            'coiling' => $summary['coiling'],
            'other_specialty' => $summary['other_specialty'],
            'rows' => $listed,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{reference: string, openings: int, rows: list<array<string, mixed>>}>
     */
    private function details(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $references = array_filter([
                ...((array) ($row['detail_references'] ?? [])),
                $row['head_detail'] ?? null,
                $row['jamb_detail'] ?? null,
            ]);

            foreach ($references as $reference) {
                $label = trim((string) $reference);

                if ($label === '') {
                    continue;
                }

                $groups[$label] ??= ['reference' => $label, 'openings' => 0, 'rows' => []];
                $groups[$label]['openings']++;
                $groups[$label]['rows'][] = $row;
            }
        }

        return array_values($groups);
    }

    /**
     * @param  array<string, mixed>  $overview
     * @param  array<string, mixed>  $summary
     */
    private function summaryText(array $overview, array $summary, int $discrepancies, int $scheduleRows): string
    {
        if ($scheduleRows === 0) {
            return $overview['project_name'].' has '.$overview['documents'].' uploaded drawings and '.$overview['sheets'].' analyzed sheets. A door schedule has not been read yet.';
        }

        $windows = (int) ($summary['windows'] ?? 0);
        $windowSentence = $windows > 0 ? ' '.$windows.($windows === 1 ? ' is a window.' : ' are windows.') : '';

        return $overview['project_name'].' has '.$summary['openings'].' scheduled openings and '.$summary['leaves'].' physical leaves. '.$summary['single'].' are single-leaf, '.$summary['double'].' are double-leaf, and '.$summary['coiling'].' are coiling assemblies.'.$windowSentence.' '.$summary['incomplete'].' openings are missing information. '.$discrepancies.' cross-check discrepancies are on the latest report.';
    }
}
