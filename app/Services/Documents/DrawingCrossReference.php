<?php

namespace App\Services\Documents;

use App\Models\Takeoff;
use App\Models\TakeoffAnalysisRun;
use App\Models\TakeoffCrossReference;
use App\Models\User;

class DrawingCrossReference
{
    public const CHECKS = [
        'schedule_vs_plan' => 'Door schedules against architectural floor plans',
        'schedule_vs_hardware' => 'Door schedules against hardware schedules',
        'schedule_vs_details' => 'Door schedules against door and frame details',
        'schedule_vs_specification' => 'Door schedules against architectural specifications',
        'schedule_vs_addenda' => 'Door schedules against addenda',
        'material_vs_specification' => 'Door materials against specification requirements',
        'fire_vs_protection' => 'Fire ratings against fire protection requirements',
        'hardware_vs_specification' => 'Hardware sets against hardware specifications',
        'dimensions_vs_details' => 'Opening dimensions against referenced details',
        'manufacturer_vs_specification' => 'Manufacturer requirements against specification sections',
    ];

    /**
     * Compare the latest completed read of every document on this takeoff.
     * Extracted rows are left as they were read.
     */
    public function compare(Takeoff $takeoff, User $user): TakeoffCrossReference
    {
        $packs = [];
        $skipped = [];

        foreach ($takeoff->documents()->orderBy('id')->get() as $document) {
            $run = TakeoffAnalysisRun::query()
                ->where('takeoff_document_id', $document->id)
                ->where('status', 'completed')
                ->latest('id')
                ->first();

            if ($run === null) {
                $skipped[] = [
                    'id' => $document->id,
                    'filename' => $document->original_filename,
                    'reason' => 'This drawing has not been analyzed.',
                ];

                continue;
            }

            $run->load(['items', 'pages']);
            $sameRun = $run->items->pluck('id')->all();
            $items = [];

            foreach ($run->items as $item) {
                if (! filled($item->door_number) && ! filled($item->asset_id)) {
                    continue;
                }

                if ($item->duplicate_of_id !== null && in_array((int) $item->duplicate_of_id, $sameRun, true)) {
                    continue;
                }

                $items[] = [
                    'id' => $item->id,
                    'door_number' => $item->door_number,
                    'asset_id' => $item->asset_id,
                    'page_number' => $item->page_number,
                    'drawing_number' => $item->drawing_number,
                    'schedule_row' => $item->schedule_row,
                    'opening_width' => $item->opening_width,
                    'width' => $item->width,
                    'height' => $item->height,
                    'door_material' => $item->door_material ?: $item->material,
                    'frame_material' => $item->frame_material,
                    'fire_rating' => $item->fire_rating,
                    'hardware_set' => $item->hardware_set,
                    'specification_section' => $item->specification_section,
                    'manufacturer' => $item->manufacturer,
                    'detail_references' => $item->detail_references ?? [],
                    'head_detail' => $item->head_detail,
                    'jamb_detail' => $item->jamb_detail,
                    'source_text' => $item->source_text,
                    'comments' => $item->comments,
                ];
            }

            $pages = $run->pages->map(fn ($page): array => [
                'page_number' => $page->page_number,
                'drawing_number' => $page->drawing_number,
                'sheet_title' => $page->sheet_title,
                'kinds' => $page->kinds ?? [],
            ])->all();

            $packs[] = [
                'id' => $document->id,
                'filename' => $document->original_filename,
                'document_type' => $document->document_type,
                'items' => $items,
                'pages' => $pages,
            ];
        }

        $result = $this->evaluate($packs);
        $reference = TakeoffCrossReference::query()->create([
            'takeoff_id' => $takeoff->id,
            'compared' => $result['compared'],
            'skipped' => $skipped,
            'checks' => $result['checks'],
            'created_by' => $user->id,
        ]);

        foreach ($result['findings'] as $finding) {
            $reference->discrepancies()->create([
                'takeoff_id' => $takeoff->id,
                ...$finding,
                'verification_status' => 'unverified',
                'resolution_status' => 'open',
            ]);
        }

        $takeoff->record($user, 'document.cross_referenced', 'Compared '.count($reference->compared).' analyzed drawings and left '.$reference->discrepancies()->count().' discrepancies open.');

        return $reference->load('discrepancies');
    }

    /**
     * @param  list<array{id: int, filename: string, document_type?: ?string, items: list<array<string, mixed>>, pages: list<array<string, mixed>>}>  $documents
     * @return array{compared: list<array<string, mixed>>, checks: list<array<string, mixed>>, findings: list<array<string, mixed>>}
     */
    public function evaluate(array $documents): array
    {
        $statements = [];
        $compared = [];

        foreach ($documents as $document) {
            $roles = [];

            foreach ($document['pages'] ?? [] as $page) {
                $roles = array_values(array_unique(array_merge($roles, $this->pageRoles($document, $page))));
            }

            if ($roles === []) {
                $roles = $this->pageRoles($document, null);
            }

            $compared[] = [
                'id' => $document['id'],
                'filename' => $document['filename'],
                'roles' => $roles,
            ];

            foreach ($document['items'] as $item) {
                $page = $this->pageFor($document, $item['page_number'] ?? null);
                $pageRoles = $this->pageRoles($document, $page);
                $role = $this->primaryRole($pageRoles);
                $key = $this->doorKey($item['door_number'] ?? null) ?: $this->doorKey($item['asset_id'] ?? null);

                if ($role === null || $key === '') {
                    continue;
                }

                $statements[] = [
                    'key' => $key,
                    'role' => $role,
                    'roles' => $pageRoles,
                    'document_id' => $document['id'],
                    'document' => $document['filename'],
                    'page' => $page['page_number'] ?? ($item['page_number'] ?? null),
                    'drawing_number' => $item['drawing_number'] ?? ($page['drawing_number'] ?? null),
                    'schedule_row' => $item['schedule_row'] ?? null,
                    'door_number' => $item['door_number'] ?: ($item['asset_id'] ?? $key),
                    'item_id' => $item['id'] ?? null,
                    'opening_width' => $item['opening_width'] ?? null,
                    'width' => $item['width'] ?? null,
                    'height' => $item['height'] ?? null,
                    'door_material' => $item['door_material'] ?? null,
                    'frame_material' => $item['frame_material'] ?? null,
                    'fire_rating' => $item['fire_rating'] ?? null,
                    'hardware_set' => $item['hardware_set'] ?? null,
                    'specification_section' => $item['specification_section'] ?? null,
                    'manufacturer' => $item['manufacturer'] ?? null,
                    'detail_references' => $item['detail_references'] ?? [],
                    'head_detail' => $item['head_detail'] ?? null,
                    'jamb_detail' => $item['jamb_detail'] ?? null,
                    'source_text' => $item['source_text'] ?? null,
                    'comments' => $item['comments'] ?? null,
                ];
            }
        }

        $by = [];

        foreach ($statements as $statement) {
            $by[$statement['role']][$statement['key']][] = $statement;
        }

        $findings = [];
        $seen = [];
        $checks = [];
        $schedules = $by['door_schedule'] ?? [];

        $this->againstPlans($schedules, $by['floor_plan'] ?? [], $findings, $seen, $checks);
        $this->againstHardware($schedules, $by['hardware_schedule'] ?? [], $findings, $seen, $checks);
        $this->againstDetails($schedules, $by['door_frame_detail'] ?? [], $findings, $seen, $checks);
        $this->againstSpecifications($schedules, $by['specification'] ?? [], $findings, $seen, $checks);
        $this->againstAddenda($schedules, $by['addendum'] ?? [], $findings, $seen, $checks);
        $this->materials($schedules, $by['specification'] ?? [], $findings, $seen, $checks);
        $this->fire($schedules, $statements, $findings, $seen, $checks);
        $this->hardwareSpecifications($schedules, $statements, $findings, $seen, $checks);
        $this->citedDetails($schedules, $documents, $by['door_frame_detail'] ?? [], $findings, $seen, $checks);
        $this->manufacturers($schedules, $by['specification'] ?? [], $statements, $findings, $seen, $checks);

        return ['compared' => $compared, 'checks' => $checks, 'findings' => $findings];
    }

    /**
     * @param  array{filename?: string, document_type?: ?string}|null  $document
     * @param  array<string, mixed>|null  $page
     * @return list<string>
     */
    public function pageRoles(?array $document, ?array $page): array
    {
        $document ??= [];
        $blob = $this->blob($page);
        $kinds = array_map('strval', $page['kinds'] ?? []);
        $roles = ($blob === '' && $kinds === []) ? [] : $this->matchRoles($blob, $kinds);

        if ($roles === []) {
            $type = (string) ($document['document_type'] ?? '');
            $roles = $this->matchRoles(
                strtolower(trim((string) ($document['filename'] ?? '').' '.$type)),
                $type === 'specification' ? ['specification'] : ($type === 'addendum' ? ['addendum'] : []),
            );
        }

        return $roles;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $plans
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function againstPlans(array $schedules, array $plans, array &$findings, array &$seen, array &$checks): void
    {
        $ran = $schedules !== [] && $plans !== [];
        $this->check($checks, 'schedule_vs_plan', $ran, 'A door schedule and a floor plan both need a completed analysis.');

        if (! $ran) {
            return;
        }

        $scheduleNames = $this->names($schedules);
        $planNames = $this->names($plans);

        foreach ($plans as $key => $rows) {
            if (! isset($schedules[$key])) {
                $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Door schedule', $scheduleNames), 'schedule_vs_plan', 'missing_from_schedule', 'door_number', $rows[0]['door_number'], null, 'Opening '.$rows[0]['door_number'].' appears on the floor plan and is not on the door schedule.', 'high', 'Add the opening to the door schedule or confirm it is outside this scope. The plan mark was left unchanged.'));
            }
        }

        foreach ($schedules as $key => $rows) {
            if (! isset($plans[$key])) {
                $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Floor plan', $planNames), 'schedule_vs_plan', 'missing_from_plan', 'door_number', $rows[0]['door_number'], null, 'Opening '.$rows[0]['door_number'].' is on the door schedule and was not found on the floor plans.', 'high', 'Locate the opening on the architectural plans or confirm it was removed. The schedule row was left unchanged.'));

                continue;
            }

            $this->compareSize($rows, $plans[$key], 'schedule_vs_plan', 'The door schedule and the floor plan show different opening dimensions.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $hardware
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function againstHardware(array $schedules, array $hardware, array &$findings, array &$seen, array &$checks): void
    {
        $ran = $schedules !== [] && $hardware !== [];
        $this->check($checks, 'schedule_vs_hardware', $ran, 'A door schedule and a hardware schedule both need a completed analysis.');

        if (! $ran) {
            return;
        }

        $scheduleNames = $this->names($schedules);

        foreach ($hardware as $key => $rows) {
            if (! isset($schedules[$key])) {
                $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Door schedule', $scheduleNames), 'schedule_vs_hardware', 'missing_from_schedule', 'hardware_set', $rows[0]['hardware_set'], null, 'Hardware schedule lists opening '.$rows[0]['door_number'].'. The door schedule does not.', 'high', 'Confirm whether this opening belongs on the door schedule. No row was added.'));
            }
        }

        foreach ($schedules as $key => $rows) {
            $scheduleSet = $this->present($rows, 'hardware_set');

            if (! isset($hardware[$key])) {
                $this->push($findings, $seen, $this->finding($scheduleSet[0]['row'] ?? $rows[0], $this->absent('Hardware schedule', $this->names($hardware)), 'schedule_vs_hardware', 'missing_hardware', 'hardware_set', $scheduleSet[0]['value'] ?? null, null, 'Opening '.$rows[0]['door_number'].' has no row on the hardware schedule.', 'medium', 'Confirm the hardware set with the hardware schedule. Nothing was copied onto the door schedule.'));

                continue;
            }

            $hardwareSet = $this->present($hardware[$key], 'hardware_set');

            if ($scheduleSet === [] && $hardwareSet !== []) {
                $this->push($findings, $seen, $this->finding($rows[0], $hardwareSet[0]['row'], 'schedule_vs_hardware', 'missing_hardware', 'hardware_set', null, $hardwareSet[0]['value'], 'The hardware schedule lists '.$hardwareSet[0]['value'].' for opening '.$rows[0]['door_number'].'. The door schedule does not show a hardware set.', 'high', 'Review both documents and choose the set manually. The door schedule was left blank.'));

                continue;
            }

            $this->compareField($rows, $hardware[$key], 'hardware_set', fn (string $left, string $right): bool => $this->token($left) === $this->token($right), 'schedule_vs_hardware', 'conflicting_hardware', 'The door schedule and the hardware schedule name different hardware sets.', 'high', 'Keep both sets until a person confirms which one applies. Neither document was changed.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $details
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function againstDetails(array $schedules, array $details, array &$findings, array &$seen, array &$checks): void
    {
        $ran = $schedules !== [] && $details !== [];
        $this->check($checks, 'schedule_vs_details', $ran, 'A door schedule and a door or frame detail both need a completed analysis.');

        if (! $ran) {
            return;
        }

        foreach ($details as $key => $rows) {
            if (! isset($schedules[$key])) {
                $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Door schedule', $this->names($schedules)), 'schedule_vs_details', 'missing_from_schedule', 'door_number', $rows[0]['door_number'], null, 'Door and frame details show opening '.$rows[0]['door_number'].'. The door schedule does not.', 'high', 'Confirm whether the detail applies to this project. No schedule row was added.'));
            }
        }

        foreach ($schedules as $key => $rows) {
            if (! isset($details[$key])) {
                continue;
            }

            $this->compareField($rows, $details[$key], 'door_material', fn (string $left, string $right): bool => $this->material($left) === $this->material($right), 'schedule_vs_details', 'conflicting_materials', 'The door schedule and the detail show different door materials.', 'high', 'Both materials stay on their source sheets until someone verifies which one applies.', $findings, $seen);
            $this->compareField($rows, $details[$key], 'frame_material', fn (string $left, string $right): bool => $this->material($left) === $this->material($right), 'schedule_vs_details', 'conflicting_materials', 'The door schedule and the detail show different frame materials.', 'high', 'Both frame materials stay on their source sheets until someone verifies which one applies.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $specs
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function againstSpecifications(array $schedules, array $specs, array &$findings, array &$seen, array &$checks): void
    {
        $ran = $schedules !== [] && $specs !== [];
        $this->check($checks, 'schedule_vs_specification', $ran, 'A door schedule and a specification both need a completed analysis.');

        if (! $ran) {
            return;
        }

        foreach ($specs as $key => $rows) {
            if (! isset($schedules[$key])) {
                $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Door schedule', $this->names($schedules)), 'schedule_vs_specification', 'missing_from_schedule', 'door_number', $rows[0]['door_number'], null, 'The specification names opening '.$rows[0]['door_number'].'. The door schedule does not.', 'medium', 'Confirm whether the specification opening belongs on the door schedule. No row was added.'));
            }
        }

        foreach ($schedules as $key => $rows) {
            $section = $this->present($rows, 'specification_section');

            if (! isset($specs[$key])) {
                if ($section === []) {
                    $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Specification', $this->names($specs)), 'schedule_vs_specification', 'missing_specification', 'specification_section', null, null, 'Opening '.$rows[0]['door_number'].' has no specification section on the door schedule.', 'medium', 'Identify the specification section manually. No section was written onto the schedule.'));
                }

                continue;
            }

            $specSection = $this->present($specs[$key], 'specification_section');

            if ($section === []) {
                $this->push($findings, $seen, $this->finding($rows[0], $specSection[0]['row'] ?? $specs[$key][0], 'schedule_vs_specification', 'missing_specification', 'specification_section', null, $specSection[0]['value'] ?? null, 'The specification has a section for opening '.$rows[0]['door_number'].'. The door schedule does not cite one.', 'medium', 'Confirm the section and enter it on the schedule yourself. The blank cell was left blank.'));
            }

            $this->compareField($rows, $specs[$key], 'specification_section', fn (string $left, string $right): bool => $this->token($left) === $this->token($right), 'schedule_vs_specification', 'conflicting_specification', 'The door schedule and the specification cite different sections.', 'high', 'Both section numbers are kept. Choose one after review.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $addenda
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function againstAddenda(array $schedules, array $addenda, array &$findings, array &$seen, array &$checks): void
    {
        $ran = $schedules !== [] && $addenda !== [];
        $this->check($checks, 'schedule_vs_addenda', $ran, 'A door schedule and an addendum both need a completed analysis.');

        if (! $ran) {
            return;
        }

        foreach ($addenda as $key => $rows) {
            foreach ($rows as $row) {
                foreach ($this->revisions($row) as $revision) {
                    $this->push($findings, $seen, $this->finding($row, isset($schedules[$this->doorKey($revision[0])]) ? $schedules[$this->doorKey($revision[0])][0] : $this->absent('Door schedule', $this->names($schedules)), 'schedule_vs_addenda', 'revised_opening', 'door_number', $revision[0], $revision[1], 'Addendum revises opening '.$revision[0].' to '.$revision[1].'.', 'high', 'Confirm the revised opening number. The door schedule number was not changed.'));
                }
            }

            if (! isset($schedules[$key])) {
                $this->push($findings, $seen, $this->finding($rows[0], $this->absent('Door schedule', $this->names($schedules)), 'schedule_vs_addenda', 'addendum_change', 'door_number', $rows[0]['door_number'], null, 'Addendum lists opening '.$rows[0]['door_number'].'. The door schedule does not.', 'high', 'Review the addendum and update the schedule manually if the opening is in scope. No row was added.'));

                continue;
            }

            $this->compareSize($schedules[$key], $rows, 'schedule_vs_addenda', 'The addendum changes the opening size for opening '.$schedules[$key][0]['door_number'].'. The door schedule still shows its original size.', $findings, $seen, 'addendum_change', 'Apply the addendum only after someone confirms it. The schedule size was left in place.');

            foreach (['door_material', 'fire_rating', 'hardware_set', 'manufacturer'] as $field) {
                $same = match ($field) {
                    'door_material' => fn (string $left, string $right): bool => $this->material($left) === $this->material($right),
                    'fire_rating' => fn (string $left, string $right): bool => $this->sameFire($left, $right),
                    default => fn (string $left, string $right): bool => $this->token($left) === $this->token($right),
                };
                $this->compareField($schedules[$key], $rows, $field, $same, 'schedule_vs_addenda', 'addendum_change', 'The addendum changes the '.$this->fieldLabel($field).' for opening '.$schedules[$key][0]['door_number'].'. The door schedule still shows its original value.', 'high', 'Apply the addendum only after someone confirms it. The schedule value was left in place.', $findings, $seen);
            }
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $specs
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function materials(array $schedules, array $specs, array &$findings, array &$seen, array &$checks): void
    {
        $ran = $schedules !== [] && $specs !== [];
        $this->check($checks, 'material_vs_specification', $ran, 'A door schedule and a specification both need a completed analysis.');

        if (! $ran) {
            return;
        }

        foreach ($schedules as $key => $rows) {
            if (! isset($specs[$key])) {
                continue;
            }

            $scheduleMaterial = $this->present($rows, 'door_material');
            $specMaterial = $this->present($specs[$key], 'door_material');

            if ($scheduleMaterial === [] && $specMaterial !== []) {
                $this->push($findings, $seen, $this->finding($rows[0], $specMaterial[0]['row'], 'material_vs_specification', 'missing_material', 'door_material', null, $specMaterial[0]['value'], 'The specification requires '.$specMaterial[0]['value'].' for opening '.$rows[0]['door_number'].'. The door schedule does not show a material.', 'medium', 'Confirm the material and enter it on the schedule. The schedule cell was left blank.'));
            }

            $this->compareField($rows, $specs[$key], 'door_material', fn (string $left, string $right): bool => $this->material($left) === $this->material($right), 'material_vs_specification', 'conflicting_materials', 'The door material on the schedule does not match the specification.', 'high', 'Both materials are kept. Do not overwrite the schedule with the specification.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  list<array<string, mixed>>  $statements
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function fire(array $schedules, array $statements, array &$findings, array &$seen, array &$checks): void
    {
        $sources = array_values(array_filter($statements, fn (array $row): bool => in_array($row['role'], ['specification', 'floor_plan', 'door_frame_detail'], true)));
        $ran = $schedules !== [] && $sources !== [];
        $this->check($checks, 'fire_vs_protection', $ran, 'A door schedule and a specification, plan, or detail both need a completed analysis.');

        if (! $ran) {
            return;
        }

        $byDoor = [];

        foreach ($sources as $row) {
            $byDoor[$row['key']][] = $row;
        }

        foreach ($schedules as $key => $rows) {
            if (! isset($byDoor[$key])) {
                continue;
            }

            $scheduleFire = $this->present($rows, 'fire_rating');
            $otherFire = $this->present($byDoor[$key], 'fire_rating');

            if ($scheduleFire === [] && $otherFire !== []) {
                $this->push($findings, $seen, $this->finding($rows[0], $otherFire[0]['row'], 'fire_vs_protection', 'missing_fire_rating', 'fire_rating', null, $otherFire[0]['value'], 'Fire protection information shows '.$otherFire[0]['value'].' for opening '.$rows[0]['door_number'].'. The door schedule has no fire rating.', 'high', 'Confirm the rating and enter it on the schedule. The blank cell was left blank.'));
            }

            $this->compareField($rows, $byDoor[$key], 'fire_rating', fn (string $left, string $right): bool => $this->sameFire($left, $right), 'fire_vs_protection', 'conflicting_fire_rating', 'The fire rating on the door schedule does not match the fire protection requirement.', 'high', 'Both ratings are kept until a person verifies which requirement applies.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  list<array<string, mixed>>  $statements
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function hardwareSpecifications(array $schedules, array $statements, array &$findings, array &$seen, array &$checks): void
    {
        $sources = array_values(array_filter($statements, function (array $row): bool {
            return in_array('hardware_specification', $row['roles'], true) || ($row['role'] === 'specification' && filled($row['hardware_set']));
        }));
        $ran = $schedules !== [] && $sources !== [];
        $this->check($checks, 'hardware_vs_specification', $ran, 'A door schedule and a hardware specification both need a completed analysis.');

        if (! $ran) {
            return;
        }

        $byDoor = [];

        foreach ($sources as $row) {
            $byDoor[$row['key']][] = $row;
        }

        foreach ($schedules as $key => $rows) {
            if (! isset($byDoor[$key])) {
                continue;
            }

            $scheduleSet = $this->present($rows, 'hardware_set');
            $specSet = $this->present($byDoor[$key], 'hardware_set');

            if ($scheduleSet === [] && $specSet !== []) {
                $this->push($findings, $seen, $this->finding($rows[0], $specSet[0]['row'], 'hardware_vs_specification', 'missing_hardware', 'hardware_set', null, $specSet[0]['value'], 'The hardware specification lists '.$specSet[0]['value'].' for opening '.$rows[0]['door_number'].'. The door schedule does not show a set.', 'medium', 'Confirm the hardware set. It was not copied onto the schedule.'));
            }

            $this->compareField($rows, $byDoor[$key], 'hardware_set', fn (string $left, string $right): bool => $this->token($left) === $this->token($right), 'hardware_vs_specification', 'conflicting_hardware', 'The hardware set on the door schedule does not match the hardware specification.', 'high', 'Both sets are kept. Confirm which specification governs this opening.', $findings, $seen);
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  list<array<string, mixed>>  $documents
     * @param  array<string, list<array<string, mixed>>>  $details
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function citedDetails(array $schedules, array $documents, array $details, array &$findings, array &$seen, array &$checks): void
    {
        $detailPages = [];

        foreach ($documents as $document) {
            foreach ($document['pages'] ?? [] as $page) {
                $roles = $this->pageRoles($document, $page);

                if (! in_array('door_frame_detail', $roles, true) && $this->primaryRole($roles) !== 'door_frame_detail') {
                    continue;
                }

                $token = $this->sheetToken($page['drawing_number'] ?? null);

                if ($token !== '') {
                    $detailPages[$token][] = ['document' => $document, 'page' => $page];
                }
            }
        }

        $ran = $schedules !== [] && ($details !== [] || $detailPages !== []);
        $this->check($checks, 'dimensions_vs_details', $ran, 'A door schedule and a referenced detail sheet both need a completed analysis.');

        if (! $ran) {
            return;
        }

        foreach ($schedules as $key => $rows) {
            foreach ($rows as $row) {
                $tokens = $this->drawingTokens(implode(' ', array_filter([
                    is_array($row['detail_references']) ? implode(' ', $row['detail_references']) : (string) $row['detail_references'],
                    (string) ($row['head_detail'] ?? ''),
                    (string) ($row['jamb_detail'] ?? ''),
                ])));

                foreach ($tokens as $token) {
                    if (! isset($detailPages[$token])) {
                        $this->push($findings, $seen, $this->finding($row, $this->absent('Detail '.$token, []), 'dimensions_vs_details', 'missing_detail', 'detail_references', $token, null, 'Opening '.$row['door_number'].' cites detail '.$token.'. That sheet is not in the analyzed set.', 'medium', 'Upload or analyze the cited detail. The schedule reference was left as printed.'));

                        continue;
                    }

                    $matches = array_values(array_filter($details[$key] ?? [], fn (array $detail): bool => $this->sheetToken($detail['drawing_number'] ?? null) === $token));

                    if ($matches === []) {
                        $page = $detailPages[$token][0]['page'];
                        $this->push($findings, $seen, $this->finding($row, [
                            'document_id' => $detailPages[$token][0]['document']['id'],
                            'document' => $detailPages[$token][0]['document']['filename'],
                            'page' => $page['page_number'] ?? null,
                            'drawing_number' => $page['drawing_number'] ?? $token,
                            'schedule_row' => null,
                            'item_id' => null,
                            'field' => 'opening_width',
                            'value' => null,
                            'source_text' => null,
                            'note' => 'This detail sheet does not state a size for opening '.$row['door_number'].'.',
                        ], 'dimensions_vs_details', 'unconfirmed_dimension', 'opening_width', $row['opening_width'] ?: $row['width'], null, 'Opening '.$row['door_number'].' cites '.$token.', and that sheet does not show this opening\'s dimensions.', 'medium', 'Check the detail sheet and confirm the opening size. The schedule size was left unchanged.'));

                        continue;
                    }

                    $this->compareSize([$row], $matches, 'dimensions_vs_details', 'The opening size on the door schedule does not match cited detail '.$token.'.', $findings, $seen);
                }
            }
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $schedules
     * @param  array<string, list<array<string, mixed>>>  $specs
     * @param  list<array<string, mixed>>  $statements
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  list<array<string, mixed>>  $checks
     */
    private function manufacturers(array $schedules, array $specs, array $statements, array &$findings, array &$seen, array &$checks): void
    {
        $hasSpec = $specs !== [] || array_filter($statements, fn (array $row): bool => $row['role'] === 'specification') !== [];
        $ran = $schedules !== [] && $hasSpec;
        $this->check($checks, 'manufacturer_vs_specification', $ran, 'A door schedule and a specification both need a completed analysis.');

        if (! $ran) {
            return;
        }

        foreach ($schedules as $key => $rows) {
            $makers = $this->present($rows, 'manufacturer');
            $section = $this->present($rows, 'specification_section');

            if ($makers === [] && isset($specs[$key])) {
                $named = $this->present($specs[$key], 'manufacturer');

                if ($named !== []) {
                    $this->push($findings, $seen, $this->finding($rows[0], $named[0]['row'], 'manufacturer_vs_specification', 'unclear_manufacturer', 'manufacturer', null, $named[0]['value'], 'The specification names '.$named[0]['value'].' for opening '.$rows[0]['door_number'].'. The door schedule does not name a manufacturer.', 'medium', 'Confirm who is responsible. No manufacturer was written onto the schedule.'));
                }
            }

            if ($makers !== [] && $section === []) {
                $this->push($findings, $seen, $this->finding($makers[0]['row'], $this->absent('Specification', $this->names($specs)), 'manufacturer_vs_specification', 'unclear_manufacturer', 'manufacturer', $makers[0]['value'], null, 'Opening '.$rows[0]['door_number'].' names '.$makers[0]['value'].' and does not cite a specification section.', 'medium', 'Confirm who is responsible for this opening. The manufacturer was left on the schedule.'));
            }

            if (! isset($specs[$key])) {
                continue;
            }

            $specMakers = $this->present($specs[$key], 'manufacturer');
            $distinct = [];

            foreach ($specMakers as $maker) {
                $distinct[$this->token($maker['value'])] = $maker;
            }

            if (count($distinct) > 1) {
                $pair = array_values($distinct);
                $this->push($findings, $seen, $this->finding($pair[0]['row'], $pair[1]['row'], 'manufacturer_vs_specification', 'unclear_manufacturer', 'manufacturer', $pair[0]['value'], $pair[1]['value'], 'Specification sections name both '.$pair[0]['value'].' and '.$pair[1]['value'].' for opening '.$rows[0]['door_number'].'.', 'high', 'Confirm the responsible manufacturer. Neither name was chosen automatically.'));
            }

            $this->compareField($rows, $specs[$key], 'manufacturer', fn (string $left, string $right): bool => $this->token($left) === $this->token($right), 'manufacturer_vs_specification', 'unclear_manufacturer', 'The manufacturer on the door schedule does not match the specification.', 'high', 'Confirm which party is responsible. Both names are kept.', $findings, $seen);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $left
     * @param  list<array<string, mixed>>  $right
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     */
    private function compareSize(array $left, array $right, string $check, string $description, array &$findings, array &$seen, string $kind = 'conflicting_dimensions', string $action = 'Both dimensions are kept. Confirm which size to build.'): void
    {
        foreach ([['opening_width', 'width'], ['height', 'height']] as [$field, $fallback]) {
            $leftValues = $this->present($left, $field) ?: $this->present($left, $fallback);
            $rightValues = $this->present($right, $field) ?: $this->present($right, $fallback);

            foreach ($leftValues as $one) {
                foreach ($rightValues as $two) {
                    if ($this->sameSize($one['value'], $two['value'])) {
                        continue;
                    }

                    $this->push($findings, $seen, $this->finding($one['row'], $two['row'], $check, $kind, $one['field'], $one['value'], $two['value'], $description.' One document shows '.$one['value'].'. The other shows '.$two['value'].'.', 'high', $action));

                    return;
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $left
     * @param  list<array<string, mixed>>  $right
     * @param  callable(string, string): bool  $same
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     */
    private function compareField(array $left, array $right, string $field, callable $same, string $check, string $kind, string $description, string $severity, string $action, array &$findings, array &$seen): void
    {
        foreach ($this->present($left, $field) as $one) {
            foreach ($this->present($right, $field) as $two) {
                if ($same($one['value'], $two['value'])) {
                    continue;
                }

                $this->push($findings, $seen, $this->finding($one['row'], $two['row'], $check, $kind, $field, $one['value'], $two['value'], $description.' One document shows '.$one['value'].'. The other shows '.$two['value'].'.', $severity, $action));

                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     * @return array<string, mixed>
     */
    private function finding(array $left, array $right, string $check, string $kind, string $field, mixed $leftValue, mixed $rightValue, string $description, string $severity, string $action): array
    {
        $sourceA = isset($left['document']) || isset($left['document_id']) ? $this->source($left, $field, $leftValue) : $left;
        $sourceB = isset($right['document']) || isset($right['document_id']) ? $this->source($right, $field, $rightValue) : $right;

        if (! isset($sourceA['field'])) {
            $sourceA['field'] = $field;
            $sourceA['value'] = $leftValue;
        }

        if (! isset($sourceB['field'])) {
            $sourceB['field'] = $field;
            $sourceB['value'] = $rightValue;
        }

        return [
            'door_number' => $left['door_number'] ?? $right['door_number'] ?? null,
            'check' => $check,
            'kind' => $kind,
            'drawing_reference' => $sourceA['drawing_number'] ?? $sourceB['drawing_number'] ?? null,
            'page_number' => $sourceA['page'] ?? $sourceB['page'] ?? null,
            'document_a_id' => $sourceA['document_id'] ?? null,
            'document_b_id' => $sourceB['document_id'] ?? null,
            'source_a' => $sourceA,
            'source_b' => $sourceB,
            'description' => $description,
            'severity' => $severity,
            'recommended_action' => $action,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function source(array $row, string $field, mixed $value): array
    {
        return [
            'document_id' => $row['document_id'] ?? null,
            'document' => $row['document'] ?? null,
            'page' => $row['page'] ?? null,
            'drawing_number' => $row['drawing_number'] ?? null,
            'schedule_row' => $row['schedule_row'] ?? null,
            'item_id' => $row['item_id'] ?? null,
            'field' => $field,
            'value' => $value,
            'source_text' => $row['source_text'] ?? null,
            'note' => $row['note'] ?? null,
        ];
    }

    /**
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    private function absent(string $label, array $names): array
    {
        return [
            'document_id' => null,
            'document' => $label,
            'page' => null,
            'drawing_number' => null,
            'schedule_row' => null,
            'item_id' => null,
            'field' => null,
            'value' => null,
            'source_text' => null,
            'note' => $names === [] ? 'Not found in the analyzed set.' : 'Not found on '.implode(', ', $names).'.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{row: array<string, mixed>, field: string, value: string}>
     */
    private function present(array $rows, string $field): array
    {
        $found = [];

        foreach ($rows as $row) {
            if (isset($row['field'], $row['value'], $row['row'])) {
                continue;
            }

            $value = trim((string) ($row[$field] ?? ''));

            if ($value !== '') {
                $found[] = ['row' => $row, 'field' => $field, 'value' => $value];
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{0: string, 1: string}>
     */
    private function revisions(array $row): array
    {
        $text = trim((string) ($row['source_text'] ?? '').' '.(string) ($row['comments'] ?? ''));
        $found = [];

        if (preg_match_all('/([A-Z]{0,3}-?\d{2,5}[A-Z]?)\s*(?:revised to|renumbered to|changed to)\s*([A-Z]{0,3}-?\d{2,5}[A-Z]?)/i', $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $found[] = [strtoupper($match[1]), strtoupper($match[2])];
            }
        }

        return $found;
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     */
    private function check(array &$checks, string $code, bool $ran, string $waiting): void
    {
        $checks[] = [
            'check' => $code,
            'label' => self::CHECKS[$code],
            'ran' => $ran,
            'reason' => $ran ? null : $waiting,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, true>  $seen
     * @param  array<string, mixed>  $finding
     */
    private function push(array &$findings, array &$seen, array $finding): void
    {
        $finger = implode('|', [
            $finding['check'],
            $finding['kind'],
            $finding['door_number'],
            $finding['source_a']['document_id'] ?? '',
            $finding['source_b']['document_id'] ?? '',
            $finding['source_a']['field'] ?? '',
            $finding['source_a']['value'] ?? '',
            $finding['source_b']['value'] ?? '',
        ]);

        if (isset($seen[$finger])) {
            return;
        }

        $seen[$finger] = true;
        $findings[] = $finding;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>|null  $page
     */
    private function pageFor(array $document, mixed $pageNumber): ?array
    {
        foreach ($document['pages'] ?? [] as $page) {
            if ((int) ($page['page_number'] ?? 0) === (int) $pageNumber) {
                return $page;
            }
        }

        return ($document['pages'][0] ?? null) ?: null;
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
     * @param  list<string>  $kinds
     * @return list<string>
     */
    private function matchRoles(string $blob, array $kinds): array
    {
        $roles = [];
        $blob = strtolower($blob);

        if (str_contains($blob, 'addend') || in_array('addendum', $kinds, true)) {
            $roles[] = 'addendum';
        }

        if (str_contains($blob, 'hardware schedule') || in_array('hardware_schedule', $kinds, true)) {
            $roles[] = 'hardware_schedule';
        }

        if (preg_match('/door\s*(?:and\s+|\/\s*)?(?:frame\s+)?schedule|schedule\s+of\s+doors|opening\s+schedule|doors?\s+schedule|window\s+schedule|schedule\s+of\s+windows|windows?\s+schedule/', $blob) === 1 || in_array('door_schedule', $kinds, true)) {
            $roles[] = 'door_schedule';
        }

        if (str_contains($blob, 'specification') || in_array('specification', $kinds, true)) {
            $roles[] = 'specification';
        }

        if (preg_match('/floor\s+plan/', $blob) === 1) {
            $roles[] = 'floor_plan';
        }

        if (preg_match('/frame\s+detail|door\s+detail|\belevation\b/', $blob) === 1) {
            $roles[] = 'door_frame_detail';
        }

        if (! in_array('floor_plan', $roles, true) && preg_match('/\bdetails?\b/', $blob) === 1) {
            $roles[] = 'door_frame_detail';
        }

        if (in_array('drawing_detail', $kinds, true) && ! in_array('floor_plan', $roles, true) && ! in_array('door_frame_detail', $roles, true)) {
            $roles[] = str_contains($blob, 'plan') ? 'floor_plan' : 'door_frame_detail';
        }

        if (in_array('specification', $roles, true) && str_contains($blob, 'hardware')) {
            $roles[] = 'hardware_specification';
        }

        if (in_array('specification', $roles, true) && str_contains($blob, 'fire')) {
            $roles[] = 'fire_specification';
        }

        return array_values(array_unique($roles));
    }

    /**
     * @param  array<string, mixed>|null  $page
     */
    private function blob(?array $page): string
    {
        if ($page === null) {
            return '';
        }

        return strtolower(trim(implode(' ', array_filter([
            $page['sheet_title'] ?? null,
            $page['drawing_number'] ?? null,
        ]))));
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $grouped
     * @return list<string>
     */
    private function names(array $grouped): array
    {
        $names = [];

        foreach ($grouped as $rows) {
            foreach ($rows as $row) {
                if (! empty($row['document'])) {
                    $names[$row['document']] = $row['document'];
                }
            }
        }

        return array_values($names);
    }

    /**
     * @return list<string>
     */
    private function drawingTokens(string $value): array
    {
        preg_match_all('/[A-Z]{1,3}\s*-?\s*\d{2,4}(?:\.\d+)?/i', strtoupper($value), $matches);
        $tokens = [];

        foreach ($matches[0] ?? [] as $match) {
            $token = $this->sheetToken($match);

            if ($token !== '') {
                $tokens[$token] = $token;
            }
        }

        return array_values($tokens);
    }

    private function sheetToken(mixed $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $value)));
    }

    private function doorKey(mixed $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $value)));
    }

    private function token(string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
    }

    private function material(string $value): string
    {
        $text = strtolower($value);

        if (preg_match('/\bhollow\s+metal\b|\bhm\b/', $text) === 1) {
            return 'hollow metal';
        }

        if (preg_match('/\bstainless\b|\bss\b/', $text) === 1) {
            return 'stainless steel';
        }

        if (preg_match('/\balumin/', $text) === 1) {
            return 'aluminum';
        }

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    private function sameSize(string $left, string $right): bool
    {
        $a = $this->inches($left);
        $b = $this->inches($right);

        if ($a !== null && $b !== null) {
            return abs($a - $b) <= 0.5;
        }

        return $this->token($left) === $this->token($right);
    }

    private function sameFire(string $left, string $right): bool
    {
        $a = $this->fireMinutes($left);
        $b = $this->fireMinutes($right);

        if ($a !== null && $b !== null) {
            return $a === $b;
        }

        return $this->token($left) === $this->token($right);
    }

    private function inches(string $value): ?float
    {
        $text = str_replace(['′', '″', '’', '”'], ["'", '"', "'", '"'], trim($value));

        if ($text === '') {
            return null;
        }

        if (preg_match("/(\\d+)\\s*'\\s*-?\\s*(\\d+)?(?:\\s+(\\d+)\\s*\\/\\s*(\\d+))?/", $text, $match) === 1) {
            $inches = ((int) $match[1] * 12) + (int) ($match[2] ?? 0);

            if (($match[4] ?? '') !== '' && (int) $match[4] !== 0) {
                $inches += (int) $match[3] / (int) $match[4];
            }

            return (float) $inches;
        }

        if (! str_contains($text, "'") && preg_match('/(\\d+(?:\\.\\d+)?)\\s*(?:"|in\\b)?/', $text, $match) === 1) {
            return (float) $match[1];
        }

        return null;
    }

    private function fireMinutes(string $value): ?int
    {
        $text = strtolower(trim($value));

        if ($text === '') {
            return null;
        }

        if (preg_match('/\b(non[-\s]?rated|not rated|n\/r|nr)\b/', $text) === 1) {
            return 0;
        }

        if (preg_match('/(\d+)\s*-\s*1\s*\/\s*2\s*(?:hr|hour)/', $text, $match) === 1) {
            return ((int) $match[1] * 60) + 30;
        }

        if (preg_match('/(\d+)\s*\/\s*(\d+)\s*(?:hr|hour)/', $text, $match) === 1 && (int) $match[2] !== 0) {
            return (int) round(((int) $match[1] / (int) $match[2]) * 60);
        }

        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:hr|hour)/', $text, $match) === 1) {
            return (int) round(((float) $match[1]) * 60);
        }

        if (preg_match('/(\d+)\s*(?:min|minute)/', $text, $match) === 1) {
            return (int) $match[1];
        }

        return null;
    }

    private function fieldLabel(string $field): string
    {
        return str_replace('_', ' ', $field);
    }
}
