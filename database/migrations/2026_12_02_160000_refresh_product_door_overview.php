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

        DB::statement('DROP VIEW IF EXISTS product_door_overview');
        DB::statement('CREATE VIEW product_door_overview AS '.$this->select());
        $this->refreshSecureOverview();
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS product_door_overview');
    }

    private function select(): string
    {
        return <<<SQL
SELECT
    p.id,
    p.uuid,
    p.name,
    p.abbreviation,
    p.sku,
    kind_lookup.name AS kind,
    p.manufacturer_id,
    m.name AS manufacturer_name,
    p.product_type_id,
    product_type.name AS type_name,
    p.product_category_id,
    categ.name AS category_name,
    p.product_subcategory_id,
    sub.name AS subcategory_name,
    sub.kind AS subcategory_kind,
    p.product_model_id,
    product_model.name AS model_name,
    sci.name AS sci_standard,
    cam.name AS cam_lift_hinge,
    stc.name AS stc_rating,
    p.ada,
    fire.name AS fire_label,
    thickness.name AS thickness,
    p.rf_shielding,
    p.description,
    p.notes,
    p.area_tested,
    p.weight,
    p.window_glass_type_id AS glass_type_id,
    glass.name AS glass_type_name,
    p.window_glazing_type_id AS glazing_type_id,
    glazing.name AS glazing_type_name,
    p.window_seal_id AS seal_id,
    window_seal.name AS seal_name,
    p.created_by AS created_by_id,
    creator.name AS created_by_name,
    p.updated_by AS updated_by_id,
    editor.name AS updated_by_name,
    DATE_FORMAT(p.created_at, '%m/%d/%Y') AS created_on,
    DATE_FORMAT(p.updated_at, '%m/%d/%Y') AS updated_on,
    {$this->jsonList("JSON_OBJECT('id', c.id, 'name', c.name)", 'product_door_configuration pc INNER JOIN door_configurations c ON c.id = pc.door_configuration_id', 'pc.product_id = p.id', 'c.name', 'configuration_rows')} AS configurations,
    {$this->jsonList("JSON_OBJECT('id', f.id, 'name', f.name)", 'product_door_frame pf INNER JOIN door_frames f ON f.id = pf.door_frame_id', 'pf.product_id = p.id', 'f.name', 'frame_rows')} AS frames,
    {$this->jsonList("JSON_OBJECT('id', panel.id, 'name', panel.name)", 'product_door_panel pp INNER JOIN door_panels panel ON panel.id = pp.door_panel_id', 'pp.product_id = p.id', 'panel.name', 'panel_rows')} AS panels,
    {$this->jsonList("JSON_OBJECT('id', finish.id, 'name', finish.name)", 'product_door_finish pfin INNER JOIN door_finishes finish ON finish.id = pfin.door_finish_id', 'pfin.product_id = p.id', 'finish.name', 'finish_rows')} AS finishes,
    {$this->jsonList("JSON_OBJECT('id', hinge.id, 'name', hinge.name)", 'product_door_hinge ph INNER JOIN door_hinges hinge ON hinge.id = ph.door_hinge_id', 'ph.product_id = p.id', 'hinge.name', 'hinge_rows')} AS hinges,
    {$this->jsonList("JSON_OBJECT('id', seal.id, 'name', seal.name)", 'product_door_sound_seal ps INNER JOIN door_sound_seals seal ON seal.id = ps.door_sound_seal_id', 'ps.product_id = p.id', 'seal.name', 'sound_seal_rows')} AS sound_seals,
    {$this->jsonList("JSON_OBJECT('id', light.id, 'name', light.name)", 'product_door_vision_light pv INNER JOIN door_vision_lights light ON light.id = pv.door_vision_light_id', 'pv.product_id = p.id', 'light.name', 'vision_light_rows')} AS vision_lights,
    {$this->jsonList("JSON_OBJECT('id', threshold.id, 'name', threshold.name)", 'product_door_threshold pt INNER JOIN door_thresholds threshold ON threshold.id = pt.door_threshold_id', 'pt.product_id = p.id', 'threshold.name', 'threshold_rows')} AS thresholds,
    {$this->jsonList("JSON_OBJECT('id', handing.id, 'name', handing.name)", 'product_door_handing phd INNER JOIN door_handings handing ON handing.id = phd.door_handing_id', 'phd.product_id = p.id', 'handing.name', 'handing_rows')} AS handings,
    {$this->jsonList("JSON_OBJECT('id', construction.id, 'name', construction.name)", 'product_door_construction pcon INNER JOIN door_constructions construction ON construction.id = pcon.door_construction_id', 'pcon.product_id = p.id', 'construction.name', 'construction_rows')} AS constructions,
    {$this->jsonList("JSON_OBJECT('id', part.id, 'name', part.name, 'abbreviation', part.abbreviation, 'description', part.description)", 'product_part link INNER JOIN products part ON part.id = link.part_id', 'link.product_id = p.id', 'part.name', 'part_rows')} AS parts,
    {$this->jsonList("JSON_OBJECT('id', door.id, 'name', door.name, 'abbreviation', door.abbreviation)", 'product_part used INNER JOIN products door ON door.id = used.product_id', 'used.part_id = p.id', 'door.name', 'door_rows')} AS doors,
    {$this->jsonList("JSON_OBJECT('id', sp.id, 'tax_state_id', sp.tax_state_id, 'price', sp.price, 'markup_percent', sp.markup_percent, 'min_markup_percent', sp.min_markup_percent, 'tax_rate', COALESCE(sp.tax_rate, ts.rate), 'tax_state', JSON_OBJECT('id', ts.id, 'name', ts.name, 'rate', ts.rate))", 'product_state_prices sp INNER JOIN tax_states ts ON ts.id = sp.tax_state_id', 'sp.product_id = p.id', 'ts.name', 'state_price_rows')} AS state_prices,
    {$this->jsonList("JSON_OBJECT('id', op.id, 'operation', op.operation, 'user_id', op.user_id, 'user_name', actor.name, 'happened_on', DATE_FORMAT(op.created_at, '%m/%d/%Y'))", 'product_operations op LEFT JOIN users actor ON actor.id = op.user_id', 'op.product_id = p.id', 'op.id', 'operation_rows')} AS operations
FROM products p
LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
LEFT JOIN product_types product_type ON product_type.id = p.product_type_id
LEFT JOIN product_categories categ ON categ.id = p.product_category_id
LEFT JOIN product_subcategories sub ON sub.id = p.product_subcategory_id
LEFT JOIN product_models product_model ON product_model.id = p.product_model_id
LEFT JOIN product_kinds kind_lookup ON kind_lookup.id = p.kind_id
LEFT JOIN product_sci_standards sci ON sci.id = p.sci_standard_id
LEFT JOIN product_cam_lift_hinges cam ON cam.id = p.cam_lift_hinge_id
LEFT JOIN product_stc_ratings stc ON stc.id = p.stc_rating_id
LEFT JOIN product_fire_labels fire ON fire.id = p.fire_label_id
LEFT JOIN product_thicknesses thickness ON thickness.id = p.thickness_id
LEFT JOIN window_glass_types glass ON glass.id = p.window_glass_type_id
LEFT JOIN window_glazing_types glazing ON glazing.id = p.window_glazing_type_id
LEFT JOIN window_seals window_seal ON window_seal.id = p.window_seal_id
LEFT JOIN users creator ON creator.id = p.created_by
LEFT JOIN users editor ON editor.id = p.updated_by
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

    private function refreshSecureOverview(): void
    {
        $found = DB::select(
            'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
            [DB::getDatabaseName(), 'product_secure_overview'],
        );

        if ($found === []) {
            return;
        }

        $key = '(SELECT cipher_key FROM product_cipher_keys ORDER BY id LIMIT 1)';
        $plain = "CAST(AES_DECRYPT(s.payload, {$key}) AS CHAR)";
        $value = fn (string $path): string => "JSON_UNQUOTE(JSON_EXTRACT({$plain}, '{$path}'))";
        $json = fn (string $path): string => "JSON_EXTRACT({$plain}, '{$path}')";

        DB::statement('DROP VIEW IF EXISTS product_secure_overview');
        DB::statement('CREATE VIEW product_secure_overview AS '.<<<SQL
SELECT
    s.product_id AS id,
    {$plain} AS document,
    {$value('$.name')} AS name,
    {$value('$.abbreviation')} AS abbreviation,
    {$value('$.sku')} AS sku,
    {$value('$.kind')} AS kind,
    {$value('$.description')} AS description,
    {$value('$.notes')} AS notes,
    {$value('$.sci_standard')} AS sci_standard,
    {$value('$.cam_lift_hinge')} AS cam_lift_hinge,
    {$value('$.stc_rating')} AS stc_rating,
    CASE {$value('$.ada')}
        WHEN '1' THEN 1
        WHEN 'true' THEN 1
        WHEN '0' THEN 0
        WHEN 'false' THEN 0
        ELSE NULL
    END AS ada,
    {$value('$.fire_label')} AS fire_label,
    {$value('$.thickness')} AS thickness,
    {$value('$.rf_shielding')} AS rf_shielding,
    {$value('$.manufacturer_name')} AS manufacturer_name,
    {$value('$.category_name')} AS category_name,
    {$value('$.subcategory_name')} AS subcategory_name,
    {$value('$.created_by_name')} AS created_by_name,
    {$value('$.updated_by_name')} AS updated_by_name,
    {$value('$.created_on')} AS created_on,
    {$value('$.updated_on')} AS updated_on,
    DATE_FORMAT(s.created_at, '%m/%d/%Y') AS stored_on,
    DATE_FORMAT(s.updated_at, '%m/%d/%Y') AS changed_on,
    {$json('$.configurations')} AS configurations,
    {$json('$.frames')} AS frames,
    {$json('$.panels')} AS panels,
    {$json('$.finishes')} AS finishes,
    {$json('$.hinges')} AS hinges,
    {$json('$.sound_seals')} AS sound_seals,
    {$json('$.vision_lights')} AS vision_lights,
    {$json('$.thresholds')} AS thresholds,
    {$json('$.handings')} AS handings,
    {$json('$.constructions')} AS constructions,
    {$json('$.parts')} AS parts,
    {$json('$.doors')} AS doors,
    {$json('$.state_prices')} AS state_prices,
    {$json('$.operations')} AS operations
FROM product_secure_store s
SQL);
    }
};
