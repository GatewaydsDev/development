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

        DB::statement('DROP VIEW IF EXISTS product_catalog_options');
        DB::statement($this->view());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS product_catalog_options');
    }

    private function view(): string
    {
        return <<<SQL
            CREATE VIEW product_catalog_options AS
            SELECT
                {$this->objects('id, name', 'product_categories', 'sort_order, name')} AS categories,
                {$this->subcategories()} AS subcategories,
                {$this->types()} AS types,
                {$this->models()} AS models,
                {$this->objects('id, name', 'manufacturers', 'name')} AS manufacturers,
                {$this->names('product_thicknesses')} AS thicknesses,
                {$this->names('product_sci_standards')} AS sci_standards,
                {$this->names('product_cam_lift_hinges')} AS cam_lift_hinges,
                {$this->names('product_stc_ratings')} AS stc_ratings,
                {$this->names('product_fire_labels')} AS fire_labels,
                {$this->objects('id, name', 'door_frames', 'name')} AS frames,
                {$this->objects('id, name', 'door_panels', 'name')} AS panels,
                {$this->objects('id, name', 'door_finishes', 'name')} AS finishes,
                {$this->objects('id, name', 'door_hinges', 'name')} AS hinges,
                {$this->objects('id, name', 'door_sound_seals', 'name')} AS sound_seals,
                {$this->objects('id, name', 'door_vision_lights', 'name')} AS vision_lights,
                {$this->objects('id, name', 'door_thresholds', 'name')} AS thresholds,
                {$this->objects('id, name', 'door_configurations', 'name')} AS configurations,
                {$this->objects('id, name', 'door_handings', 'name')} AS handings,
                {$this->objects('id, name', 'door_constructions', 'name')} AS constructions,
                {$this->objects('id, name', 'window_glass_types', 'name')} AS glass_types,
                {$this->objects('id, name', 'window_glazing_types', 'name')} AS glazing_types,
                {$this->objects('id, name', 'window_seals', 'name')} AS seals,
                {$this->parts()} AS parts,
                {$this->taxStates()} AS tax_states
        SQL;
    }

    private function objects(string $columns, string $table, string $order): string
    {
        $fields = implode(', ', array_map(
            fn (string $column): string => "'{$column}', {$column}",
            array_map('trim', explode(',', $columns)),
        ));

        return <<<SQL
            COALESCE((
                SELECT JSON_ARRAYAGG(item)
                FROM (
                    SELECT JSON_OBJECT({$fields}) AS item
                    FROM {$table}
                    ORDER BY {$order}
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }

    private function names(string $table): string
    {
        return <<<SQL
            COALESCE((
                SELECT JSON_ARRAYAGG(name)
                FROM (
                    SELECT name
                    FROM {$table}
                    ORDER BY name
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }

    private function subcategories(): string
    {
        return <<<'SQL'
            COALESCE((
                SELECT JSON_ARRAYAGG(item)
                FROM (
                    SELECT JSON_OBJECT(
                        'id', product_subcategories.id,
                        'name', product_subcategories.name,
                        'product_category_id', product_subcategories.product_category_id,
                        'kind', product_subcategories.kind
                    ) AS item
                    FROM product_subcategories
                    INNER JOIN product_categories
                        ON product_categories.id = product_subcategories.product_category_id
                    ORDER BY product_categories.sort_order, product_subcategories.sort_order, product_subcategories.name
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }

    private function types(): string
    {
        return <<<'SQL'
            COALESCE((
                SELECT JSON_ARRAYAGG(item)
                FROM (
                    SELECT JSON_OBJECT(
                        'id', id,
                        'name', name,
                        'allows_parts', allows_parts
                    ) AS item
                    FROM product_types
                    WHERE name IN ('Door', 'Window', 'Part')
                    ORDER BY sort_order, name
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }

    private function models(): string
    {
        return <<<'SQL'
            COALESCE((
                SELECT JSON_ARRAYAGG(item)
                FROM (
                    SELECT JSON_OBJECT(
                        'id', product_models.id,
                        'name', product_models.name,
                        'product_id', (
                            SELECT MIN(products.id)
                            FROM products
                            WHERE products.product_model_id = product_models.id
                        )
                    ) AS item
                    FROM product_models
                    ORDER BY product_models.name
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }

    private function parts(): string
    {
        return <<<'SQL'
            COALESCE((
                SELECT JSON_ARRAYAGG(item)
                FROM (
                    SELECT JSON_OBJECT(
                        'id', products.id,
                        'name', products.name,
                        'abbreviation', products.abbreviation,
                        'description', products.description
                    ) AS item
                    FROM products
                    INNER JOIN product_kinds ON product_kinds.id = products.kind_id
                    WHERE LOWER(product_kinds.name) = 'part'
                    ORDER BY products.name
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }

    private function taxStates(): string
    {
        return <<<'SQL'
            COALESCE((
                SELECT JSON_ARRAYAGG(item)
                FROM (
                    SELECT JSON_OBJECT(
                        'id', id,
                        'name', name,
                        'rate', rate
                    ) AS item
                    FROM tax_states
                    ORDER BY name
                ) ordered_rows
            ), JSON_ARRAY())
        SQL;
    }
};
