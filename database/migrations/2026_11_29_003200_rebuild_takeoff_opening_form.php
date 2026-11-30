<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS takeoff_opening_form');
        DB::statement('CREATE VIEW takeoff_opening_form AS '.$this->select());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS takeoff_opening_form');
    }

    private function select(): string
    {
        return <<<SQL
SELECT
    o.id,
    o.uuid,
    o.takeoff_id,
    o.group_id,
    o.tag,
    o.callout,
    o.counted_tag,
    o.is_bulk,
    o.opening_type,
    o.door_configuration_id,
    dc.name AS door_type_name,
    o.location,
    o.building_name,
    CAST(o.quantity AS CHAR) AS quantity,
    o.product_category,
    CAST(o.width AS CHAR) AS width,
    CAST(o.height AS CHAR) AS height,
    CAST(o.depth AS CHAR) AS depth,
    o.scheduled_thickness,
    o.thickness_uncertain,
    o.dimension_unit,
    o.frame_type,
    CAST(o.frame_width AS CHAR) AS frame_width,
    CAST(o.frame_height AS CHAR) AS frame_height,
    CAST(o.frame_depth AS CHAR) AS frame_depth,
    o.handing,
    o.hardware_set,
    o.glazing,
    o.finish,
    o.door_panel,
    o.door_hinge,
    o.sound_seal,
    o.vision_light,
    o.door_threshold,
    o.manufacturer,
    o.product_model,
    o.product_id,
    pr.name AS product_name,
    pr.sku AS product_sku,
    o.scope,
    o.commercial_status,
    CAST(o.price_override AS CHAR) AS price_override,
    o.price_override_reason,
    o.notes,
    o.exclusions,
    o.assumptions,
    o.disposition,
    o.disposition_reason,
    o.waived_checks,
    o.acoustic_requirement,
    o.rf_requirement,
    o.fire_requirement,
    o.ballistic_requirement,
    o.other_requirements,
    o.verified_acoustic,
    o.verified_rf,
    o.verified_fire,
    o.verified_ballistic,
    o.verification_status,
    o.verified_by,
    vu.name AS verifier_name,
    o.verified_at,
    o.requirement_document_id,
    o.requirement_page,
    o.requirement_section,
    o.template_id,
    o.template_snapshot,
    o.needs_review,
    o.sort_order,
    o.updated_at,
    {$this->jsonList($this->costObject('c'), 'takeoff_costs c LEFT JOIN products cp ON cp.id = c.product_id', 'c.opening_id = o.id', 'c.sort_order, c.id', 'opening_cost_rows')} AS costs,
    {$this->jsonList($this->markerObject('m'), 'takeoff_markers m', 'm.opening_id = o.id', 'm.id', 'opening_marker_rows')} AS markers,
    {$this->jsonList($this->referenceObject('r'), 'takeoff_references r', 'r.opening_id = o.id', 'r.id', 'opening_reference_rows')} AS `references`
FROM takeoff_openings o
LEFT JOIN products pr ON pr.id = o.product_id
LEFT JOIN door_configurations dc ON dc.id = o.door_configuration_id
LEFT JOIN users vu ON vu.id = o.verified_by
SQL;
    }

    private function jsonList(string $value, string $from, string $where, string $order, string $alias): string
    {
        return <<<SQL
COALESCE((
    SELECT JSON_ARRAYAGG(item)
    FROM (
        SELECT {$value} AS item
        FROM {$from}
        WHERE {$where}
        ORDER BY {$order}
    ) {$alias}
), JSON_ARRAY())
SQL;
    }

    private function costObject(string $alias): string
    {
        return <<<SQL
JSON_OBJECT(
    'id', {$alias}.id,
    'takeoff_id', {$alias}.takeoff_id,
    'opening_id', {$alias}.opening_id,
    'group_id', {$alias}.group_id,
    'product_id', {$alias}.product_id,
    'product_name', cp.name,
    'product_sku', cp.sku,
    'kind', {$alias}.kind,
    'price_scope', {$alias}.price_scope,
    'basis', {$alias}.basis,
    'description', {$alias}.description,
    'amount', CAST({$alias}.amount AS CHAR),
    'labor_hours', CAST({$alias}.labor_hours AS CHAR),
    'hourly_rate', CAST({$alias}.hourly_rate AS CHAR),
    'from_template', {$alias}.from_template = 1,
    'sort_order', {$alias}.sort_order,
    'created_at', CAST({$alias}.created_at AS CHAR),
    'updated_at', CAST({$alias}.updated_at AS CHAR)
)
SQL;
    }

    private function markerObject(string $alias): string
    {
        return <<<SQL
JSON_OBJECT(
    'id', {$alias}.id,
    'opening_id', {$alias}.opening_id,
    'document_id', {$alias}.document_id,
    'page', {$alias}.page,
    'x', CAST({$alias}.x AS CHAR),
    'y', CAST({$alias}.y AS CHAR),
    'x2', CAST({$alias}.x2 AS CHAR),
    'y2', CAST({$alias}.y2 AS CHAR),
    'label_x', CAST({$alias}.label_x AS CHAR),
    'label_y', CAST({$alias}.label_y AS CHAR),
    'created_at', CAST({$alias}.created_at AS CHAR),
    'updated_at', CAST({$alias}.updated_at AS CHAR)
)
SQL;
    }

    private function referenceObject(string $alias): string
    {
        return <<<SQL
JSON_OBJECT(
    'id', {$alias}.id,
    'opening_id', {$alias}.opening_id,
    'document_id', {$alias}.document_id,
    'page', {$alias}.page,
    'section', {$alias}.section,
    'note', {$alias}.note,
    'created_at', CAST({$alias}.created_at AS CHAR),
    'updated_at', CAST({$alias}.updated_at AS CHAR)
)
SQL;
    }
};
