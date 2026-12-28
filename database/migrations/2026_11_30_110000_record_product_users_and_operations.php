<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->after('tax_rate')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        Schema::create('product_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation', 40);
            $table->timestamp('created_at')->nullable();

            $table->index(['product_id', 'id'], 'product_operation_product_idx');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS product_door_overview');
        DB::statement('CREATE VIEW product_door_overview AS '.$this->select());
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS product_door_overview');
            DB::statement('CREATE VIEW product_door_overview AS '.$this->previousSelect());
        }

        Schema::dropIfExists('product_operations');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
        });
    }

    private function previousSelect(): string
    {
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
    {$this->jsonList("JSON_OBJECT('id', c.id, 'name', c.name)", 'product_door_configuration pc INNER JOIN door_configurations c ON c.id = pc.door_configuration_id', 'pc.product_id = p.id', 'c.name', 'configuration_rows')} AS configurations,
    {$this->jsonList("JSON_OBJECT('id', f.id, 'name', f.name)", 'product_door_frame pf INNER JOIN door_frames f ON f.id = pf.door_frame_id', 'pf.product_id = p.id', 'f.name', 'frame_rows')} AS frames,
    {$this->jsonList("JSON_OBJECT('id', panel.id, 'name', panel.name)", 'product_door_panel pp INNER JOIN door_panels panel ON panel.id = pp.door_panel_id', 'pp.product_id = p.id', 'panel.name', 'panel_rows')} AS panels,
    {$this->jsonList("JSON_OBJECT('id', finish.id, 'name', finish.name)", 'product_door_finish pfin INNER JOIN door_finishes finish ON finish.id = pfin.door_finish_id', 'pfin.product_id = p.id', 'finish.name', 'finish_rows')} AS finishes,
    {$this->jsonList("JSON_OBJECT('id', hinge.id, 'name', hinge.name)", 'product_door_hinge ph INNER JOIN door_hinges hinge ON hinge.id = ph.door_hinge_id', 'ph.product_id = p.id', 'hinge.name', 'hinge_rows')} AS hinges,
    {$this->jsonList("JSON_OBJECT('id', seal.id, 'name', seal.name)", 'product_door_sound_seal ps INNER JOIN door_sound_seals seal ON seal.id = ps.door_sound_seal_id', 'ps.product_id = p.id', 'seal.name', 'sound_seal_rows')} AS sound_seals,
    {$this->jsonList("JSON_OBJECT('id', light.id, 'name', light.name)", 'product_door_vision_light pv INNER JOIN door_vision_lights light ON light.id = pv.door_vision_light_id', 'pv.product_id = p.id', 'light.name', 'vision_light_rows')} AS vision_lights,
    {$this->jsonList("JSON_OBJECT('id', threshold.id, 'name', threshold.name)", 'product_door_threshold pt INNER JOIN door_thresholds threshold ON threshold.id = pt.door_threshold_id', 'pt.product_id = p.id', 'threshold.name', 'threshold_rows')} AS thresholds,
    {$this->jsonList("JSON_OBJECT('id', handing.id, 'name', handing.name)", 'product_door_handing phd INNER JOIN door_handings handing ON handing.id = phd.door_handing_id', 'phd.product_id = p.id', 'handing.name', 'handing_rows')} AS handings,
    {$this->jsonList("JSON_OBJECT('id', construction.id, 'name', construction.name)", 'product_door_construction pcon INNER JOIN door_constructions construction ON construction.id = pcon.door_construction_id', 'pcon.product_id = p.id', 'construction.name', 'construction_rows')} AS constructions
FROM products p
LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
LEFT JOIN product_categories categ ON categ.id = p.product_category_id
LEFT JOIN product_subcategories sub ON sub.id = p.product_subcategory_id
SQL;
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
LEFT JOIN product_categories categ ON categ.id = p.product_category_id
LEFT JOIN product_subcategories sub ON sub.id = p.product_subcategory_id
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
};
