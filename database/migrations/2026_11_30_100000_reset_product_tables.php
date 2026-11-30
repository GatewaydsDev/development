<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Empty the product catalog and start each id at 1.
     * Projects, takeoffs, and services stay. Links from those rows back to a product are cleared.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $this->clearLinks();

            foreach ($this->tables() as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $this->emptyTable($table);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function down(): void
    {
        // The removed product rows cannot be put back.
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        return [
            'product_part',
            'product_state_prices',
            'product_door_construction',
            'product_door_configuration',
            'product_door_handing',
            'product_door_frame',
            'product_door_panel',
            'product_door_hinge',
            'product_door_finish',
            'product_door_sound_seal',
            'product_door_vision_light',
            'product_door_threshold',
            'supplier_quotation_items',
            'takeoff_supplier_quote_items',
            'products',
            'product_subcategories',
            'product_categories',
            'product_types',
            'product_models',
            'product_service_types',
            'door_constructions',
            'door_configurations',
            'door_handings',
            'door_frames',
            'door_panels',
            'door_hinges',
            'door_finishes',
            'door_sound_seals',
            'door_vision_lights',
            'door_thresholds',
        ];
    }

    private function clearLinks(): void
    {
        $links = [
            'takeoff_openings' => ['product_id', 'door_configuration_id'],
            'takeoff_costs' => ['product_id'],
            'takeoff_opening_inclusions' => ['product_id', 'door_configuration_id'],
            'takeoff_assembly_templates' => ['product_id'],
            'bid_scope_products' => ['product_id'],
            'project_scopes' => ['product_id'],
            'quotation_product_fields' => ['product_id'],
            'supplier_quotation_opening_lines' => ['product_id'],
        ];

        foreach ($links as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $present = array_values(array_filter(
                $columns,
                fn (string $column): bool => Schema::hasColumn($table, $column),
            ));

            if ($present === []) {
                continue;
            }

            DB::table($table)->where(function ($query) use ($present): void {
                foreach ($present as $column) {
                    $query->orWhereNotNull($column);
                }
            })->update(array_fill_keys($present, null));
        }
    }

    private function emptyTable(string $table): void
    {
        try {
            DB::statement('TRUNCATE TABLE `'.$table.'`');
        } catch (QueryException) {
            DB::statement('DELETE FROM `'.$table.'`');
            DB::statement('ALTER TABLE `'.$table.'` AUTO_INCREMENT = 1');
        }
    }
};
