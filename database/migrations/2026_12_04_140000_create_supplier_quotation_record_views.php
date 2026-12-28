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

        foreach ($this->views() as $name => $select) {
            DB::statement('DROP VIEW IF EXISTS '.$name);
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (array_reverse(array_keys($this->views())) as $name) {
            DB::statement('DROP VIEW IF EXISTS '.$name);
        }
    }

    /**
     * Simple single-table views. MySQL can insert, update, and delete through them.
     *
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'supplier_quotation_records' => <<<'SQL'
SELECT
    id,
    uuid,
    takeoff_id,
    contact_id,
    supplier_name,
    quote_number,
    revision_label,
    quote_date,
    expires_at,
    storage_path,
    original_filename,
    included_scope,
    exclusions,
    pricing_notes,
    created_by,
    created_at,
    updated_at
FROM supplier_quotations
SQL,
            'supplier_quotation_item_records' => <<<'SQL'
SELECT
    id,
    supplier_quotation_id,
    product_id,
    unit_price,
    notes,
    sort_order,
    created_at,
    updated_at
FROM supplier_quotation_items
SQL,
            'supplier_quotation_revision_records' => <<<'SQL'
SELECT
    id,
    supplier_quotation_id,
    label,
    notes,
    revised_by,
    revised_on,
    sort_order,
    created_at,
    updated_at
FROM supplier_quotation_revisions
SQL,
            'supplier_quotation_opening_records' => <<<'SQL'
SELECT
    id,
    supplier_quotation_id,
    takeoff_opening_id,
    decision,
    created_at,
    updated_at
FROM supplier_quotation_openings
SQL,
            'supplier_quotation_opening_line_records' => <<<'SQL'
SELECT
    id,
    supplier_quotation_id,
    takeoff_opening_id,
    product_id,
    service_id,
    unit_price,
    notes,
    sort_order,
    created_at,
    updated_at
FROM supplier_quotation_opening_lines
SQL,
        ];
    }
};
