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
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'supplier_quotation_form' => $this->form(),
            'supplier_quotation_takeoff_options' => $this->takeoffOptions(),
        ];
    }

    private function form(): string
    {
        return <<<SQL
SELECT
    q.id,
    q.uuid,
    q.takeoff_id,
    t.uuid AS takeoff_uuid,
    t.title AS takeoff_title,
    t.updated_at AS takeoff_updated_at,
    p.project_number,
    p.name AS project_name,
    q.contact_id,
    {$this->supplierName()} AS supplier_name,
    q.quote_number,
    COALESCE((
        SELECT GROUP_CONCAT(r.label ORDER BY r.sort_order, r.id SEPARATOR ', ')
        FROM supplier_quotation_revisions r
        WHERE r.supplier_quotation_id = q.id
            AND r.label IS NOT NULL
            AND r.label <> ''
    ), q.revision_label) AS revision_label,
    q.quote_date,
    q.expires_at,
    CASE
        WHEN q.expires_at IS NOT NULL AND q.expires_at < CURDATE() THEN 1
        ELSE 0
    END AS expired,
    q.included_scope,
    q.exclusions,
    q.pricing_notes,
    q.storage_path,
    q.original_filename,
    q.updated_at,
    (
        SELECT COUNT(*)
        FROM supplier_quotation_items i
        WHERE i.supplier_quotation_id = q.id
    ) AS item_count,
    CASE
        WHEN (
            SELECT COUNT(*)
            FROM supplier_quotation_items i
            WHERE i.supplier_quotation_id = q.id
        ) = 0 THEN NULL
        ELSE CAST((
            SELECT COALESCE(SUM(i.unit_price), 0)
            FROM supplier_quotation_items i
            WHERE i.supplier_quotation_id = q.id
        ) AS CHAR)
    END AS total,
    {$this->jsonList($this->itemObject(), 'supplier_quotation_items i LEFT JOIN products pr ON pr.id = i.product_id', 'i.supplier_quotation_id = q.id', 'i.sort_order, i.id', 'item_rows')} AS items,
    {$this->jsonList($this->revisionObject(), 'supplier_quotation_revisions r', 'r.supplier_quotation_id = q.id', 'r.sort_order, r.id', 'revision_rows')} AS revisions,
    {$this->jsonList($this->openingObject(), 'supplier_quotation_openings l INNER JOIN takeoff_openings o ON o.id = l.takeoff_opening_id', 'l.supplier_quotation_id = q.id', 'o.id', 'opening_rows')} AS openings
FROM supplier_quotations q
LEFT JOIN takeoffs t ON t.id = q.takeoff_id
LEFT JOIN projects p ON p.id = t.project_id
LEFT JOIN contact_directory_contacts c ON c.id = q.contact_id
LEFT JOIN contact_companies co ON co.id = c.company_id
SQL;
    }

    private function takeoffOptions(): string
    {
        return <<<SQL
SELECT
    t.id,
    t.uuid,
    t.title,
    t.revision_number,
    t.updated_at,
    p.project_number,
    p.name AS project_name,
    {$this->jsonList($this->openingOptionObject(), 'takeoff_openings o', 'o.takeoff_id = t.id', 'o.id', 'takeoff_opening_rows')} AS openings,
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

    private function supplierName(): string
    {
        return <<<'SQL'
COALESCE(
    NULLIF(TRIM(c.supplier_name), ''),
    CASE
        WHEN NULLIF(TRIM(co.name), '') IS NULL THEN NULLIF(TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))), '')
        WHEN NULLIF(TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))), '') IS NULL THEN NULLIF(TRIM(co.name), '')
        ELSE CONCAT(TRIM(co.name), ' · ', TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))))
    END,
    q.supplier_name
)
SQL;
    }

    private function itemObject(): string
    {
        return <<<'SQL'
JSON_OBJECT(
    'product_id', i.product_id,
    'product_name', pr.name,
    'unit_price', CAST(i.unit_price AS CHAR),
    'notes', i.notes
)
SQL;
    }

    private function revisionObject(): string
    {
        return <<<'SQL'
JSON_OBJECT(
    'label', r.label,
    'notes', r.notes,
    'revised_by', r.revised_by,
    'revised_on', DATE_FORMAT(r.revised_on, '%Y-%m-%d')
)
SQL;
    }

    private function openingObject(): string
    {
        return <<<SQL
JSON_OBJECT(
    'id', o.id,
    'label', CONCAT({$this->openingLabel('o')}, ' · ', CONCAT(UPPER(LEFT(o.opening_type, 1)), SUBSTRING(o.opening_type, 2))),
    'opening_type', o.opening_type,
    'decision', COALESCE(l.decision, 'pending')
)
SQL;
    }

    private function openingOptionObject(): string
    {
        return <<<SQL
JSON_OBJECT(
    'id', o.id,
    'label', CONCAT({$this->openingLabel('o')}, ' · ', CONCAT(UPPER(LEFT(o.opening_type, 1)), SUBSTRING(o.opening_type, 2))),
    'opening_type', o.opening_type,
    'quantity', CAST(o.quantity AS CHAR),
    'fire_requirement', o.fire_requirement,
    'ballistic_requirement', o.ballistic_requirement,
    'scheduled_thickness', o.scheduled_thickness
)
SQL;
    }

    private function openingLabel(string $alias): string
    {
        return <<<SQL
CASE
    WHEN {$alias}.is_bulk = 1 THEN CONCAT('Bulk ', COALESCE(NULLIF(TRIM({$alias}.tag), ''), {$alias}.opening_type))
    ELSE COALESCE(NULLIF(TRIM({$alias}.tag), ''), CONCAT('Untagged ', {$alias}.opening_type))
END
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
