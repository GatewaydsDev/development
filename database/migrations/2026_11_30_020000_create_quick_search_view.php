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

        DB::statement('DROP VIEW IF EXISTS quick_search');
        DB::statement('CREATE VIEW quick_search AS '.$this->select());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS quick_search');
    }

    private function select(): string
    {
        return implode(' UNION ALL ', [
            $this->contacts(),
            $this->projects(),
            $this->takeoffs(),
            $this->quotations(),
            $this->supplierQuotations(),
            $this->products(),
            $this->bids(),
        ]);
    }

    private function contacts(): string
    {
        return <<<SQL
SELECT
    'contacts' AS kind,
    row_data.uuid,
    CASE
        WHEN row_data.contact_type = 'supplier' THEN row_data.supplier_label
        WHEN row_data.person IS NOT NULL THEN row_data.person
        ELSE row_data.supplier_label
    END AS title,
    CONCAT_WS(
        ' · ',
        CASE
            WHEN row_data.contact_type = 'supplier'
                AND row_data.person IS NOT NULL
                AND row_data.person <> row_data.supplier_label
                THEN row_data.person
            ELSE NULL
        END,
        row_data.primary_phone,
        row_data.primary_email,
        row_data.company_name
    ) AS detail,
    row_data.search_text,
    row_data.contact_type,
    row_data.updated_at,
    row_data.phones,
    row_data.emails,
    row_data.offerings
FROM (
    SELECT
        c.uuid,
        c.contact_type,
        c.updated_at,
        NULLIF(TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))), '') AS person,
        CASE
            WHEN NULLIF(TRIM(c.supplier_name), '') IS NOT NULL THEN TRIM(c.supplier_name)
            WHEN NULLIF(TRIM(co.name), '') IS NULL THEN NULLIF(TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))), '')
            WHEN NULLIF(TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))), '') IS NULL THEN TRIM(co.name)
            ELSE CONCAT(TRIM(co.name), ' · ', TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))))
        END AS supplier_label,
        NULLIF(TRIM(co.name), '') AS company_name,
        (
            SELECT p.phone_number
            FROM contact_directory_contact_phone_numbers p
            WHERE p.contact_id = c.id AND p.is_primary = 1
            ORDER BY p.id
            LIMIT 1
        ) AS primary_phone,
        (
            SELECT e.email_address
            FROM contact_directory_contact_email_addresses e
            WHERE e.contact_id = c.id AND e.is_primary = 1
            ORDER BY e.id
            LIMIT 1
        ) AS primary_email,
        CONCAT_WS(
            ' ',
            c.supplier_name,
            c.first_name,
            c.last_name,
            c.website,
            c.job_title,
            co.name,
            (
                SELECT GROUP_CONCAT(p.phone_number SEPARATOR ' ')
                FROM contact_directory_contact_phone_numbers p
                WHERE p.contact_id = c.id
            ),
            (
                SELECT GROUP_CONCAT(e.email_address SEPARATOR ' ')
                FROM contact_directory_contact_email_addresses e
                WHERE e.contact_id = c.id
            ),
            (
                SELECT GROUP_CONCAT(o.name SEPARATOR ' ')
                FROM contact_directory_supplier_offerings o
                WHERE o.contact_id = c.id
            )
        ) AS search_text,
        {$this->jsonList("JSON_OBJECT('phone_number', p.phone_number, 'label', p.label, 'is_primary', p.is_primary = 1)", 'contact_directory_contact_phone_numbers p', 'p.contact_id = c.id', 'p.is_primary DESC, p.id', 'phone_rows')} AS phones,
        {$this->jsonList("JSON_OBJECT('email_address', e.email_address, 'label', e.label, 'is_primary', e.is_primary = 1)", 'contact_directory_contact_email_addresses e', 'e.contact_id = c.id', 'e.is_primary DESC, e.id', 'email_rows')} AS emails,
        {$this->jsonList("JSON_OBJECT('kind', o.kind, 'name', o.name)", 'contact_directory_supplier_offerings o', 'o.contact_id = c.id', 'o.sort_order, o.id', 'offering_rows')} AS offerings
    FROM contact_directory_contacts c
    LEFT JOIN contact_companies co ON co.id = c.company_id AND co.deleted_at IS NULL
    WHERE c.deleted_at IS NULL
) row_data
SQL;
    }

    private function projects(): string
    {
        return <<<'SQL'
SELECT
    'projects' AS kind,
    p.uuid,
    p.name AS title,
    NULLIF(TRIM(p.project_number), '') AS detail,
    CONCAT_WS(' ', p.name, p.project_number) AS search_text,
    NULL AS contact_type,
    p.updated_at,
    CAST(NULL AS JSON) AS phones,
    CAST(NULL AS JSON) AS emails,
    CAST(NULL AS JSON) AS offerings
FROM projects p
SQL;
    }

    private function takeoffs(): string
    {
        return <<<'SQL'
SELECT
    'takeoffs' AS kind,
    t.uuid,
    t.title,
    CONCAT_WS(
        ' · ',
        NULLIF(TRIM(p.project_number), ''),
        NULLIF(TRIM(p.name), ''),
        CONCAT(UPPER(LEFT(REPLACE(t.status, '_', ' '), 1)), SUBSTRING(REPLACE(t.status, '_', ' '), 2))
    ) AS detail,
    CONCAT_WS(' ', t.title, p.name, p.project_number) AS search_text,
    NULL AS contact_type,
    t.updated_at,
    CAST(NULL AS JSON) AS phones,
    CAST(NULL AS JSON) AS emails,
    CAST(NULL AS JSON) AS offerings
FROM takeoffs t
LEFT JOIN projects p ON p.id = t.project_id
SQL;
    }

    private function quotations(): string
    {
        return <<<'SQL'
SELECT
    'quotations' AS kind,
    q.uuid,
    COALESCE(NULLIF(TRIM(q.quotation_number), ''), NULLIF(TRIM(q.title), ''), 'Quote') AS title,
    CONCAT_WS(
        ' · ',
        NULLIF(TRIM(q.title), ''),
        NULLIF(TRIM(p.name), ''),
        CONCAT(UPPER(LEFT(q.status, 1)), SUBSTRING(q.status, 2))
    ) AS detail,
    CONCAT_WS(' ', q.quotation_number, q.title, p.name, p.project_number) AS search_text,
    NULL AS contact_type,
    q.updated_at,
    CAST(NULL AS JSON) AS phones,
    CAST(NULL AS JSON) AS emails,
    CAST(NULL AS JSON) AS offerings
FROM quotations q
LEFT JOIN projects p ON p.id = q.project_id
SQL;
    }

    private function supplierQuotations(): string
    {
        return <<<'SQL'
SELECT
    'supplier_quotations' AS kind,
    q.uuid,
    COALESCE(NULLIF(TRIM(q.quote_number), ''), NULLIF(TRIM(q.supplier_name), ''), 'Supplier quote') AS title,
    CONCAT_WS(
        ' · ',
        NULLIF(TRIM(q.supplier_name), ''),
        NULLIF(TRIM(t.title), ''),
        DATE_FORMAT(q.quote_date, '%m/%d/%Y')
    ) AS detail,
    CONCAT_WS(' ', q.supplier_name, q.quote_number, t.title) AS search_text,
    NULL AS contact_type,
    q.updated_at,
    CAST(NULL AS JSON) AS phones,
    CAST(NULL AS JSON) AS emails,
    CAST(NULL AS JSON) AS offerings
FROM supplier_quotations q
LEFT JOIN takeoffs t ON t.id = q.takeoff_id
SQL;
    }

    private function products(): string
    {
        return <<<'SQL'
SELECT
    'products' AS kind,
    pr.uuid,
    pr.name AS title,
    CONCAT_WS(
        ' · ',
        NULLIF(TRIM(pr.sku), ''),
        NULLIF(TRIM(m.name), ''),
        CONCAT(UPPER(LEFT(pr.kind, 1)), SUBSTRING(pr.kind, 2))
    ) AS detail,
    CONCAT_WS(' ', pr.name, pr.sku, pr.abbreviation, m.name) AS search_text,
    NULL AS contact_type,
    pr.updated_at,
    CAST(NULL AS JSON) AS phones,
    CAST(NULL AS JSON) AS emails,
    CAST(NULL AS JSON) AS offerings
FROM products pr
LEFT JOIN manufacturers m ON m.id = pr.manufacturer_id
SQL;
    }

    private function bids(): string
    {
        return <<<'SQL'
SELECT
    'bids' AS kind,
    b.uuid,
    COALESCE(NULLIF(TRIM(p.name), ''), 'Bid') AS title,
    CONCAT_WS(' · ', NULLIF(TRIM(p.project_number), ''), 'Bid') AS detail,
    CONCAT_WS(' ', p.name, p.project_number) AS search_text,
    NULL AS contact_type,
    b.updated_at,
    CAST(NULL AS JSON) AS phones,
    CAST(NULL AS JSON) AS emails,
    CAST(NULL AS JSON) AS offerings
FROM bids b
LEFT JOIN projects p ON p.id = b.project_id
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
