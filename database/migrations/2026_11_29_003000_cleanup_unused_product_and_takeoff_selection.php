<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropRetiredProductColumns();

        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('takeoff_opening_form')) {
            return;
        }

        DB::statement('RENAME TABLE takeoff_opening_form TO takeoff_opening_form_previous');
        DB::statement(<<<'SQL'
CREATE VIEW takeoff_opening_form AS
SELECT
    base.*,
    openings.building_name,
    CAST(openings.frame_width AS CHAR) AS frame_width,
    CAST(openings.frame_height AS CHAR) AS frame_height,
    CAST(openings.frame_depth AS CHAR) AS frame_depth,
    openings.door_panel,
    openings.door_hinge,
    openings.sound_seal,
    openings.vision_light,
    openings.door_threshold
FROM takeoff_opening_form_previous AS base
INNER JOIN takeoff_openings AS openings ON openings.id = base.id
SQL);
        DB::statement('DROP VIEW takeoff_opening_form_previous');
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'description_title')) {
                $table->string('description_title')->nullable();
            }

            if (! Schema::hasColumn('products', 'spec_sections')) {
                $table->json('spec_sections')->nullable();
            }

            if (! Schema::hasColumn('products', 'spec_pdf_path')) {
                $table->string('spec_pdf_path')->nullable();
            }
        });
    }

    private function dropRetiredProductColumns(): void
    {
        $columns = array_values(array_filter(
            ['description_title', 'spec_sections', 'spec_pdf_path'],
            fn (string $column): bool => Schema::hasColumn('products', $column),
        ));

        if ($columns === []) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS product_door_overview');
        }

        Schema::table('products', function (Blueprint $table) use ($columns): void {
            $table->dropColumn($columns);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('CREATE VIEW product_door_overview AS '.$this->productOverview());
        }
    }

    private function productOverview(): string
    {
        $json = fn (string $value, string $from, string $where, string $order, string $alias): string => <<<SQL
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

        return <<<SQL
SELECT
    p.id,
    p.uuid,
    p.name,
    p.abbreviation,
    p.sku,
    p.kind,
    p.manufacturer_id,
    m.name AS manufacturer_name,
    p.product_type_id,
    p.product_category_id,
    categ.name AS category_name,
    p.product_subcategory_id,
    sub.name AS subcategory_name,
    sub.kind AS subcategory_kind,
    p.stc_rating,
    p.ada,
    p.fire_label,
    p.thickness,
    p.description,
    p.notes,
    {$json("JSON_OBJECT('id', c.id, 'name', c.name)", 'product_door_configuration pc INNER JOIN door_configurations c ON c.id = pc.door_configuration_id', 'pc.product_id = p.id', 'c.name', 'configuration_rows')} AS configurations,
    {$json("JSON_OBJECT('id', f.id, 'name', f.name)", 'product_door_frame pf INNER JOIN door_frames f ON f.id = pf.door_frame_id', 'pf.product_id = p.id', 'f.name', 'frame_rows')} AS frames,
    {$json("JSON_OBJECT('id', panel.id, 'name', panel.name)", 'product_door_panel pp INNER JOIN door_panels panel ON panel.id = pp.door_panel_id', 'pp.product_id = p.id', 'panel.name', 'panel_rows')} AS panels,
    {$json("JSON_OBJECT('id', finish.id, 'name', finish.name)", 'product_door_finish pfin INNER JOIN door_finishes finish ON finish.id = pfin.door_finish_id', 'pfin.product_id = p.id', 'finish.name', 'finish_rows')} AS finishes,
    {$json("JSON_OBJECT('id', hinge.id, 'name', hinge.name)", 'product_door_hinge ph INNER JOIN door_hinges hinge ON hinge.id = ph.door_hinge_id', 'ph.product_id = p.id', 'hinge.name', 'hinge_rows')} AS hinges,
    {$json("JSON_OBJECT('id', seal.id, 'name', seal.name)", 'product_door_sound_seal ps INNER JOIN door_sound_seals seal ON seal.id = ps.door_sound_seal_id', 'ps.product_id = p.id', 'seal.name', 'sound_seal_rows')} AS sound_seals,
    {$json("JSON_OBJECT('id', light.id, 'name', light.name)", 'product_door_vision_light pv INNER JOIN door_vision_lights light ON light.id = pv.door_vision_light_id', 'pv.product_id = p.id', 'light.name', 'vision_light_rows')} AS vision_lights,
    {$json("JSON_OBJECT('id', threshold.id, 'name', threshold.name)", 'product_door_threshold pt INNER JOIN door_thresholds threshold ON threshold.id = pt.door_threshold_id', 'pt.product_id = p.id', 'threshold.name', 'threshold_rows')} AS thresholds,
    {$json("JSON_OBJECT('id', handing.id, 'name', handing.name)", 'product_door_handing phd INNER JOIN door_handings handing ON handing.id = phd.door_handing_id', 'phd.product_id = p.id', 'handing.name', 'handing_rows')} AS handings,
    {$json("JSON_OBJECT('id', construction.id, 'name', construction.name)", 'product_door_construction pcon INNER JOIN door_constructions construction ON construction.id = pcon.door_construction_id', 'pcon.product_id = p.id', 'construction.name', 'construction_rows')} AS constructions
FROM products p
LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
LEFT JOIN product_categories categ ON categ.id = p.product_category_id
LEFT JOIN product_subcategories sub ON sub.id = p.product_subcategory_id
SQL;
    }
};
