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
     * Record views are one table, so MySQL can insert, update, and delete through them.
     * Listing and form views join the author or the quotation and are read-only.
     *
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'addendum_reading_records' => <<<'SQL'
SELECT
    id,
    uuid,
    user_id,
    kind,
    title,
    source_kind,
    source_url,
    document_path,
    document_name,
    keywords,
    findings,
    counts,
    missing,
    page_count,
    created_at,
    updated_at
FROM addendum_readings
SQL,
            'addendum_reading_listing' => <<<'SQL'
SELECT
    r.id,
    r.uuid,
    r.kind,
    r.title,
    r.source_kind,
    r.source_url,
    r.document_name,
    r.keywords,
    r.page_count,
    r.updated_at,
    u.name AS author_name,
    JSON_LENGTH(r.findings) AS match_count,
    JSON_LENGTH(r.missing) AS missing_count
FROM addendum_readings r
LEFT JOIN users u ON u.id = r.user_id
SQL,
            'addendum_reading_form' => <<<'SQL'
SELECT
    r.id,
    r.uuid,
    r.user_id,
    r.kind,
    r.title,
    r.source_kind,
    r.source_url,
    r.document_path,
    r.document_name,
    r.keywords,
    r.findings,
    r.counts,
    r.missing,
    r.page_count,
    r.created_at,
    r.updated_at,
    u.name AS author_name
FROM addendum_readings r
LEFT JOIN users u ON u.id = r.user_id
SQL,
            'addendum_quotation_link_records' => <<<'SQL'
SELECT
    id,
    uuid,
    supplier_quotation_id,
    addendum_reading_id,
    kind,
    page,
    location,
    keyword,
    matched,
    excerpt,
    user_id,
    created_at,
    updated_at
FROM addendum_quotation_links
SQL,
            'addendum_quotation_link_listing' => <<<'SQL'
SELECT
    l.id,
    l.uuid,
    l.addendum_reading_id,
    l.supplier_quotation_id,
    l.kind,
    l.page,
    l.location,
    l.keyword,
    l.matched,
    l.excerpt,
    l.created_at,
    q.uuid AS quotation_uuid,
    q.quote_number,
    q.supplier_name
FROM addendum_quotation_links l
LEFT JOIN supplier_quotations q ON q.id = l.supplier_quotation_id
SQL,
            'scanner_saved_keyword_records' => <<<'SQL'
SELECT
    id,
    user_id,
    kind,
    words,
    created_at,
    updated_at
FROM scanner_saved_keywords
SQL,
            'scanner_quotation_choices' => <<<'SQL'
SELECT
    q.id,
    q.uuid,
    q.quote_number,
    q.supplier_name,
    p.name AS project_name
FROM supplier_quotations q
LEFT JOIN takeoffs t ON t.id = q.takeoff_id
LEFT JOIN projects p ON p.id = t.project_id
SQL,
        ];
    }
};
