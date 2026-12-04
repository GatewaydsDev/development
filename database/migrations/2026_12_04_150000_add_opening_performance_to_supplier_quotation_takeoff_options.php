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

        DB::statement('DROP VIEW IF EXISTS supplier_quotation_takeoff_options');
        DB::statement('CREATE VIEW supplier_quotation_takeoff_options AS '.$this->select());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS supplier_quotation_takeoff_options');
    }

    private function select(): string
    {
        $opening = <<<'SQL'
JSON_OBJECT(
    'id', o.id,
    'label', CONCAT(
        CASE
            WHEN o.is_bulk = 1 THEN CONCAT('Bulk ', COALESCE(NULLIF(TRIM(o.tag), ''), o.opening_type))
            ELSE COALESCE(NULLIF(TRIM(o.tag), ''), CONCAT('Untagged ', o.opening_type))
        END,
        ' · ',
        CONCAT(UPPER(LEFT(o.opening_type, 1)), SUBSTRING(o.opening_type, 2))
    ),
    'opening_type', o.opening_type,
    'quantity', CAST(o.quantity AS CHAR),
    'fire_requirement', o.fire_requirement,
    'ballistic_requirement', o.ballistic_requirement,
    'scheduled_thickness', o.scheduled_thickness
)
SQL;

        return <<<SQL
SELECT
    t.id,
    t.uuid,
    t.title,
    t.revision_number,
    t.updated_at,
    p.project_number,
    p.name AS project_name,
    COALESCE((
        SELECT JSON_ARRAYAGG(item)
        FROM (
            SELECT {$opening} AS item
            FROM takeoff_openings o
            WHERE o.takeoff_id = t.id
            ORDER BY o.id
        ) takeoff_opening_rows
    ), JSON_ARRAY()) AS openings,
    COALESCE((
        SELECT JSON_ARRAYAGG(contact_id)
        FROM (
            SELECT DISTINCT sq.contact_id AS contact_id
            FROM supplier_quotations sq
            WHERE sq.takeoff_id = t.id
                AND sq.contact_id IS NOT NULL
            ORDER BY sq.contact_id
        ) supplier_rows
    ), JSON_ARRAY()) AS used_supplier_ids
FROM takeoffs t
LEFT JOIN projects p ON p.id = t.project_id
SQL;
    }
};
