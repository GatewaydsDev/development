<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['addendum_reading_form', 'addendum_reading_listing', 'addendum_reading_records'] as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('addendum_readings', function (Blueprint $table) {
            $table->json('saved_search')->nullable()->after('page_count');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views() as $name => $select) {
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['addendum_reading_form', 'addendum_reading_listing', 'addendum_reading_records'] as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('addendum_readings', function (Blueprint $table) {
            $table->dropColumn('saved_search');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->previousViews() as $name => $select) {
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    /**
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
    saved_search,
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
    r.saved_search,
    r.created_at,
    r.updated_at,
    u.name AS author_name
FROM addendum_readings r
LEFT JOIN users u ON u.id = r.user_id
SQL,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function previousViews(): array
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
        ];
    }
};
