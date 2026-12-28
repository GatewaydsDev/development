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
            $table->foreignId('project_id')->nullable()->after('user_id')->constrained('projects')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->after('project_id')->constrained('leads')->nullOnDelete();
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views(true) as $name => $select) {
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
            $table->dropConstrainedForeignId('project_id');
            $table->dropConstrainedForeignId('lead_id');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views(false) as $name => $select) {
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    /**
     * @return array<string, string>
     */
    private function views(bool $linked): array
    {
        $linkColumns = $linked ? "\n    project_id,\n    lead_id," : '';
        $linkForm = $linked ? "\n    r.project_id,\n    r.lead_id," : '';

        return [
            'addendum_reading_records' => <<<SQL
SELECT
    id,
    uuid,
    user_id,{$linkColumns}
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
            'addendum_reading_form' => <<<SQL
SELECT
    r.id,
    r.uuid,
    r.user_id,{$linkForm}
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
};
