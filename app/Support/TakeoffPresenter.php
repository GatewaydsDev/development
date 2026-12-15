<?php

namespace App\Support;

use App\Models\Takeoff;
use App\Models\TakeoffCost;
use App\Models\TakeoffOpeningInclusion;
use App\Models\TakeoffDocument;
use App\Models\TakeoffGroup;
use App\Models\TakeoffMarkup;
use App\Models\TakeoffOpening;
use App\Models\TakeoffRevisionEntry;
use App\Models\TakeoffSection;
use App\Models\TakeoffSupplierQuote;
use App\Models\User;
use App\Support\NdaAccess;

class TakeoffPresenter
{
    public static function summary(Takeoff $takeoff, User $user): array
    {
        $takeoff->loadMissing(['project:id,uuid,name,project_number,is_nda', 'openings']);
        $pricing = TakeoffAccess::canViewPricing($user) ? TakeoffPricing::summarize($takeoff) : null;

        return [
            'id' => $takeoff->id,
            'uuid' => $takeoff->uuid,
            'title' => $takeoff->title,
            'status' => $takeoff->status,
            'nda' => NdaAccess::covered($takeoff),
            'revision_number' => $takeoff->revision_number,
            'revision_label' => $takeoff->revision_label,
            'opening_count' => TakeoffAccess::canViewListOpenings($user) ? $takeoff->openings->count() : null,
            'project' => $takeoff->project ? [
                'id' => $takeoff->project->id,
                'name' => $takeoff->project->name,
                'project_number' => $takeoff->project->project_number,
            ] : null,
            'estimate' => $pricing && TakeoffAccess::canViewListSelling($user) ? [
                'cost' => $pricing['cost'],
                'selling' => $pricing['selling'],
                'profit' => $pricing['profit'],
                'margin' => $pricing['margin'],
            ] : null,
            'guide' => TakeoffGuide::for($takeoff),
            'updated_at' => $takeoff->updated_at?->format('m/d/Y'),
        ];
    }

    public static function detail(Takeoff $takeoff, User $user): array
    {
        if (! $takeoff->relationLoaded('openings')) {
            $takeoff->load([
                'project:id,uuid,name,project_number,is_nda',
                'documents.uploader:id,name',
                'openings.markers',
                'markups',
                'sections',
                'openings.references',
                'openings.costs.product:id,name,sku',
                'openings.inclusions.product:id,name,sku',
                'openings.inclusions.doorConfiguration:id,name',
                'openings.inclusions.supplierQuote:id,supplier_name,quote_number',
                'openings.inclusions.supplierQuotation:id,supplier_name,quote_number',
                'openings.inclusions.taxState:id,name',
                'openings.product:id,name',
                'openings.doorConfiguration:id,name',
                'openings.verifier:id,name',
                'openings.group',
                'groups.openings',
                'groups.costs.product:id,name,sku',
                'supplierQuotes.items.product:id,name',
                'audits.user:id,name',
                'revisionEntries',
                'source.documents',
            ]);
        }

        $takeoff->loadMissing([
            'openings.inclusions.product:id,name,sku',
            'openings.inclusions.doorConfiguration:id,name',
            'openings.inclusions.supplierQuote:id,supplier_name,quote_number',
            'openings.inclusions.supplierQuotation:id,supplier_name,quote_number',
            'openings.inclusions.taxState:id,name',
            'supplierQuotes.items.product:id,name',
            'supplierQuotes.opening:id,tag,is_bulk,opening_type',
            'revisionEntries',
        ]);
        $showPricing = TakeoffAccess::canViewPricing($user);
        $showDrawings = TakeoffAccess::canViewDrawings($user);
        $showRevisions = TakeoffAccess::canViewRevisions($user);
        $showSummarization = TakeoffAccess::canViewSummarization($user);
        $pricing = $showPricing ? TakeoffPricing::summarize($takeoff) : null;
        $flags = TakeoffReview::flags($takeoff);
        $flagsByOpening = [];

        foreach ($flags as $flag) {
            $flagsByOpening[$flag['opening_id'] ?? 0][] = $flag;
        }

        $previous = null;

        if ($takeoff->source) {
            $previous = [
                'id' => $takeoff->source->id,
                'uuid' => $takeoff->source->uuid,
                'revision_number' => $takeoff->source->revision_number,
                'title' => $takeoff->source->title,
                'diff' => TakeoffRevision::diff($takeoff, $takeoff->source),
                'documents' => $takeoff->source->documents->map(fn (TakeoffDocument $document): array => self::document($document))->values()->all(),
            ];
        }

        return [
            'id' => $takeoff->id,
            'uuid' => $takeoff->uuid,
            'title' => $takeoff->title,
            'status' => $takeoff->status,
            'nda' => NdaAccess::covered($takeoff),
            'is_nda' => (bool) $takeoff->is_nda,
            'nda_signed_at' => $takeoff->nda_signed_at?->toDateString(),
            'nda_expires_at' => $takeoff->nda_expires_at?->toDateString(),
            'nda_notes' => $takeoff->nda_notes,
            'nda_user_ids' => $takeoff->ndaUsers()->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all(),
            'revision_number' => $takeoff->revision_number,
            'revision_label' => $takeoff->revision_label,
            'revisions' => $showRevisions ? $takeoff->revisionEntries->map(fn (TakeoffRevisionEntry $entry): array => [
                'id' => $entry->id,
                'number' => (string) $entry->number,
                'status' => $entry->status,
                'revised_by' => $entry->revised_by ?? '',
                'notes' => $entry->notes ?? '',
                'revised_on' => $entry->revised_on?->toDateString() ?? '',
            ])->values()->all() : [],
            'notes' => $takeoff->notes,
            'spec_fields' => TakeoffSpecFields::visible($takeoff),
            'pricing_method' => $takeoff->pricing_method,
            'markup_percent' => $showPricing ? TakeoffMoney::percent($takeoff->markup_rate) : null,
            'margin_percent' => $showPricing ? TakeoffMoney::percent($takeoff->margin_rate) : null,
            'install_pricing_method' => $takeoff->install_pricing_method ?: 'markup',
            'install_markup_percent' => $showPricing ? TakeoffMoney::percent($takeoff->install_markup_rate) : null,
            'install_margin_percent' => $showPricing ? TakeoffMoney::percent($takeoff->install_margin_rate) : null,
            'transaction_fee_applicable' => (bool) $takeoff->transaction_fee_applicable,
            'approved_at' => $takeoff->approved_at?->toIso8601String(),
            'updated_at' => $takeoff->updated_at?->toIso8601String(),
            'project' => $takeoff->project ? [
                'id' => $takeoff->project->id,
                'uuid' => $takeoff->project->uuid,
                'name' => $takeoff->project->name,
                'project_number' => $takeoff->project->project_number,
            ] : null,
            'estimate' => $pricing && $showSummarization ? [
                'cost' => $pricing['cost'],
                'selling' => $pricing['selling'],
                'profit' => $pricing['profit'],
                'margin' => $pricing['margin'],
            ] : null,
            'documents' => $showDrawings ? $takeoff->documents->map(fn (TakeoffDocument $document): array => self::document($document))->values()->all() : [],
            'proposals' => $showDrawings ? TakeoffScopeImporter::proposalsFor($takeoff) : [],
            'markups' => $showDrawings ? $takeoff->markups->map(fn (TakeoffMarkup $markup): array => [
                'id' => $markup->id,
                'document_id' => $markup->document_id,
                'page' => $markup->page,
                'kind' => $markup->kind,
                'color' => $markup->color,
                'label' => $markup->label,
                'opening_ids' => array_values(array_map('intval', $markup->opening_ids ?? [])),
                'points' => $markup->points,
            ])->values()->all() : [],
            'sections' => $showDrawings ? $takeoff->sections->map(fn (TakeoffSection $section): array => [
                'id' => $section->id,
                'document_id' => $section->document_id,
                'page' => $section->page,
                'title' => $section->title,
                'body' => $section->body,
                'x' => (float) $section->x,
                'y' => (float) $section->y,
                'x2' => (float) $section->x2,
                'y2' => (float) $section->y2,
            ])->values()->all() : [],
            'openings' => $takeoff->openings->map(function (TakeoffOpening $opening) use ($showPricing, $pricing, $flagsByOpening): array {
                return self::opening($opening, $showPricing, $pricing['openings'][$opening->id] ?? null, $flagsByOpening[$opening->id] ?? []);
            })->values()->all(),
            'groups' => $takeoff->groups->map(function (TakeoffGroup $group) use ($showPricing, $pricing): array {
                return self::group($group, $showPricing, $pricing['groups'][$group->id] ?? null);
            })->values()->all(),
            'supplier_quotes' => $takeoff->supplierQuotes->map(fn (TakeoffSupplierQuote $quote): array => self::quote($quote, $showPricing))->values()->all(),
            'flags' => $flags,
            'guide' => TakeoffGuide::for($takeoff),
            'previous' => $previous,
            'audits' => $takeoff->audits->take(50)->map(fn ($audit): array => [
                'id' => $audit->id,
                'action' => $audit->action,
                'summary' => $audit->summary,
                'user' => $audit->user?->name,
                'created_at' => $audit->created_at?->format('m/d/Y g:i A'),
            ])->values()->all(),
            'show_pricing' => $showPricing,
        ];
    }

    private static function document(TakeoffDocument $document): array
    {
        return [
            'id' => $document->id,
            'uuid' => $document->uuid,
            'original_filename' => $document->original_filename,
            'document_type' => $document->document_type,
            'revision_label' => $document->revision_label,
            'sheet_number' => $document->sheet_number,
            'sheet_title' => $document->sheet_title,
            'page_count' => $document->page_count,
            'rotation' => (int) ($document->rotation ?? 0),
            'size' => $document->size,
            'uploaded_at' => $document->created_at?->toIso8601String(),
            'uploader' => $document->relationLoaded('uploader') ? $document->uploader?->name : null,
            'download_url' => route('admin.takeoffs.documents.show', ['takeoff' => $document->takeoff_id, 'document' => $document]),
        ];
    }

    /**
     * @param  list<array{code: string, message: string, opening_id: ?int}>  $flags
     * @param  array{cost: string, selling: string, profit: string, margin: ?string}|null  $estimate
     */
    private static function opening(TakeoffOpening $opening, bool $showPricing, ?array $estimate, array $flags): array
    {
        return [
            'id' => $opening->id,
            'uuid' => $opening->uuid,
            'tag' => $opening->tag,
            'callout' => $opening->callout,
            'label' => $opening->label(),
            'is_bulk' => $opening->is_bulk,
            'opening_type' => $opening->opening_type,
            'door_configuration_id' => $opening->door_configuration_id,
            'door_type' => $opening->doorConfiguration?->name,
            'location' => $opening->location,
            'building_name' => $opening->building_name,
            'quantity' => (string) $opening->quantity,
            'product_category' => $opening->product_category,
            'width' => $opening->width !== null ? (string) $opening->width : null,
            'height' => $opening->height !== null ? (string) $opening->height : null,
            'depth' => $opening->depth !== null ? (string) $opening->depth : null,
            'scheduled_thickness' => $opening->scheduled_thickness,
            'thickness_uncertain' => (bool) $opening->thickness_uncertain,
            'dimension_unit' => $opening->dimension_unit,
            'frame_type' => $opening->frame_type,
            'frame_width' => $opening->frame_width !== null ? (string) $opening->frame_width : null,
            'frame_height' => $opening->frame_height !== null ? (string) $opening->frame_height : null,
            'frame_depth' => $opening->frame_depth !== null ? (string) $opening->frame_depth : null,
            'handing' => $opening->handing,
            'hardware_set' => $opening->hardware_set,
            'glazing' => $opening->glazing,
            'finish' => $opening->finish,
            'door_panel' => $opening->door_panel,
            'door_hinge' => $opening->door_hinge,
            'sound_seal' => $opening->sound_seal,
            'vision_light' => $opening->vision_light,
            'door_threshold' => $opening->door_threshold,
            'manufacturer' => $opening->manufacturer,
            'product_model' => $opening->product_model,
            'product_id' => $opening->product_id,
            'product_name' => $opening->product?->name,
            'scope' => $opening->scope,
            'commercial_status' => $opening->commercial_status ?: 'unverified',
            'price_override' => $showPricing && $opening->price_override !== null ? (string) $opening->price_override : null,
            'price_override_reason' => $showPricing ? $opening->price_override_reason : null,
            'notes' => $opening->notes,
            'exclusions' => $opening->exclusions,
            'assumptions' => $opening->assumptions,
            'disposition' => $opening->disposition,
            'disposition_reason' => $opening->disposition_reason,
            'waived_checks' => $opening->waived_checks ?? [],
            'acoustic_requirement' => $opening->acoustic_requirement,
            'rf_requirement' => $opening->rf_requirement,
            'fire_requirement' => $opening->fire_requirement,
            'ballistic_requirement' => $opening->ballistic_requirement,
            'other_requirements' => $opening->other_requirements,
            'verified_acoustic' => $opening->verified_acoustic,
            'verified_rf' => $opening->verified_rf,
            'verified_fire' => $opening->verified_fire,
            'verified_ballistic' => $opening->verified_ballistic,
            'verification_status' => $opening->verification_status,
            'verified_by' => $opening->verifier?->name,
            'verified_at' => $opening->verified_at?->toIso8601String(),
            'requirement_document_id' => $opening->requirement_document_id,
            'requirement_page' => $opening->requirement_page,
            'requirement_section' => $opening->requirement_section,
            'template_id' => $opening->template_id,
            'template_snapshot' => $opening->template_snapshot,
            'needs_review' => $opening->needs_review,
            'group_id' => $opening->group_id,
            'updated_at' => $opening->updated_at?->toIso8601String(),
            'markers' => $opening->markers->map(fn ($marker): array => [
                'id' => $marker->id,
                'document_id' => $marker->document_id,
                'page' => $marker->page,
                'x' => (string) $marker->x,
                'y' => (string) $marker->y,
                'x2' => $marker->x2 !== null ? (string) $marker->x2 : null,
                'y2' => $marker->y2 !== null ? (string) $marker->y2 : null,
                'label_x' => $marker->label_x !== null ? (string) $marker->label_x : null,
                'label_y' => $marker->label_y !== null ? (string) $marker->label_y : null,
            ])->values()->all(),
            'references' => $opening->references->map(fn ($reference): array => [
                'id' => $reference->id,
                'document_id' => $reference->document_id,
                'page' => $reference->page,
                'section' => $reference->section,
                'note' => $reference->note,
            ])->values()->all(),
            'costs' => $showPricing ? $opening->costs->map(fn (TakeoffCost $cost): array => self::cost($cost))->values()->all() : [],
            'inclusions' => $opening->inclusions->map(fn (TakeoffOpeningInclusion $inclusion): array => self::inclusion($inclusion, $showPricing))->values()->all(),
            'estimate' => $showPricing ? $estimate : null,
            'flags' => $flags,
        ];
    }

    /**
     * @param  array{cost: string, selling: string, profit: string, margin: ?string, quantity: string}|null  $estimate
     */
    private static function group(TakeoffGroup $group, bool $showPricing, ?array $estimate): array
    {
        return [
            'id' => $group->id,
            'uuid' => $group->uuid,
            'name' => $group->name,
            'manual' => $group->manual,
            'mismatch' => $group->mismatch,
            'opening_ids' => $group->openings->pluck('id')->values()->all(),
            'costs' => $showPricing ? $group->costs->map(fn (TakeoffCost $cost): array => self::cost($cost))->values()->all() : [],
            'estimate' => $showPricing ? $estimate : null,
        ];
    }

    /**
     * @return array{id: int, product_id: ?int, product_name: ?string, product_sku: ?string, supplier_quote_id: ?int, supplier_name: ?string, quote_number: ?string, unit_price: ?string, inclusion: string, notes: ?string, confirmed_at: ?string}
     */
    private static function inclusion(TakeoffOpeningInclusion $inclusion, bool $showPricing): array
    {
        return [
            'id' => $inclusion->id,
            'product_id' => $inclusion->product_id,
            'product_name' => $inclusion->product?->name,
            'product_sku' => $inclusion->product?->sku,
            'door_configuration_id' => $inclusion->door_configuration_id,
            'configuration_name' => $inclusion->doorConfiguration?->name,
            'handing' => $inclusion->handing,
            'frame_type' => $inclusion->frame_type,
            'door_panel' => $inclusion->door_panel,
            'finish' => $inclusion->finish,
            'door_hinge' => $inclusion->door_hinge,
            'sound_seal' => $inclusion->sound_seal,
            'vision_light' => $inclusion->vision_light,
            'door_threshold' => $inclusion->door_threshold,
            'supplier_quote_id' => $inclusion->supplier_quote_id,
            'supplier_quotation_id' => $inclusion->supplier_quotation_id,
            'supplier_name' => $inclusion->supplier_name ?: $inclusion->supplierQuotation?->supplier_name ?: $inclusion->supplierQuote?->supplier_name,
            'quote_number' => $inclusion->supplierQuotation?->quote_number ?: $inclusion->supplierQuote?->quote_number,
            'tax_state_id' => $inclusion->tax_state_id,
            'state_name' => $inclusion->taxState?->abbreviation() ?: $inclusion->taxState?->name,
            'unit_price' => $showPricing && $inclusion->unit_price !== null ? (string) $inclusion->unit_price : null,
            'inclusion' => $inclusion->inclusion ?: TakeoffOpeningInclusion::PENDING,
            'notes' => $inclusion->notes,
            'confirmed_at' => $inclusion->confirmed_at?->toIso8601String(),
        ];
    }

    private static function cost(TakeoffCost $cost): array
    {
        return [
            'id' => $cost->id,
            'kind' => $cost->kind,
            'price_scope' => $cost->price_scope ?: 'supply',
            'product_id' => $cost->product_id,
            'product_name' => $cost->product?->name,
            'product_sku' => $cost->product?->sku,
            'basis' => $cost->basis,
            'description' => $cost->description,
            'amount' => $cost->amount !== null ? (string) $cost->amount : null,
            'labor_hours' => $cost->labor_hours !== null ? (string) $cost->labor_hours : null,
            'hourly_rate' => $cost->hourly_rate !== null ? (string) $cost->hourly_rate : null,
            'from_template' => $cost->from_template,
        ];
    }

    private static function quote(TakeoffSupplierQuote $quote, bool $showPricing): array
    {
        $expired = $quote->expires_at ? $quote->expires_at->startOfDay()->lt(now()->startOfDay()) : false;

        return [
            'id' => $quote->id,
            'uuid' => $quote->uuid,
            'supplier_name' => $quote->supplier_name,
            'quote_number' => $quote->quote_number,
            'revision_label' => $quote->revision_label,
            'quote_date' => $quote->quote_date?->format('m/d/Y'),
            'expires_at' => $quote->expires_at?->format('m/d/Y'),
            'expired' => $expired,
            'opening_id' => $quote->opening_id,
            'opening_label' => $quote->opening?->label(),
            'group_id' => $quote->group_id,
            'supersedes_id' => $quote->supersedes_id,
            'included_scope' => $quote->included_scope,
            'exclusions' => $quote->exclusions,
            'pricing_notes' => $showPricing ? $quote->pricing_notes : null,
            'accepted_at' => $quote->accepted_at?->toIso8601String(),
            'has_attachment' => $showPricing && filled($quote->storage_path),
            'original_filename' => $showPricing ? $quote->original_filename : null,
            'products' => $quote->items->map(fn ($item): array => [
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'unit_price' => $showPricing && $item->unit_price !== null ? (string) $item->unit_price : null,
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }

    public static function lineDescription(TakeoffOpening $opening): string
    {
        $size = self::size($opening);
        $scope = match ($opening->scope) {
            'supply' => 'Supply only',
            'installation' => 'Installation only',
            default => 'Supply and installation',
        };
        $parts = array_filter([
            $opening->label(),
            ucfirst($opening->opening_type),
            $opening->doorConfiguration?->name,
            $opening->product_category,
            $size,
            $scope,
            $opening->location ? 'Location: '.$opening->location : null,
            ($opening->manufacturer || $opening->product_model)
                ? 'Proposed: '.trim($opening->manufacturer.' '.$opening->product_model)
                : null,
        ]);

        return implode(' — ', $parts);
    }

    public static function size(TakeoffOpening $opening): ?string
    {
        if ($opening->width === null && $opening->height === null) {
            return null;
        }

        $parts = array_filter([
            $opening->width !== null ? (string) $opening->width : null,
            $opening->height !== null ? (string) $opening->height : null,
            $opening->depth !== null ? (string) $opening->depth.' deep' : null,
        ]);

        return implode(' x ', $parts).' '.$opening->dimension_unit;
    }
}
