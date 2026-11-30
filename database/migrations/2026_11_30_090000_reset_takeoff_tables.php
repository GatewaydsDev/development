<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Empty every takeoff and the quotations that belong to one, then start the ids at 1.
     * Door and window type lists, assembly templates, projects, and products stay.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            if (Schema::hasTable('project_control_openings') && Schema::hasColumn('project_control_openings', 'takeoff_opening_id')) {
                DB::table('project_control_openings')->whereNotNull('takeoff_opening_id')->update([
                    'takeoff_opening_id' => null,
                ]);
            }

            foreach ($this->tables() as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $this->emptyTable($table);
            }

            if (Schema::hasTable('jobs')) {
                DB::table('jobs')->where('payload', 'like', '%AnalyzeConstructionDocument%')->delete();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function down(): void
    {
        // The removed takeoff rows cannot be put back.
    }

    /**
     * Child rows first. MySQL still accepts either order while foreign key checks are off.
     *
     * @return list<string>
     */
    private function tables(): array
    {
        return [
            'supplier_quotation_opening_lines',
            'supplier_quotation_openings',
            'supplier_quotation_items',
            'supplier_quotation_revisions',
            'supplier_quotations',
            'takeoff_extracted_items',
            'takeoff_document_pages',
            'takeoff_analysis_runs',
            'takeoff_cross_discrepancies',
            'takeoff_cross_references',
            'takeoff_rfq_lines',
            'takeoff_rfq_packages',
            'takeoff_opening_inclusions',
            'takeoff_markers',
            'takeoff_references',
            'takeoff_costs',
            'takeoff_supplier_quote_items',
            'takeoff_supplier_quotes',
            'takeoff_quotation_lines',
            'takeoff_markups',
            'takeoff_sections',
            'takeoff_supplier_requests',
            'takeoff_revision_entries',
            'takeoff_audits',
            'takeoff_openings',
            'takeoff_groups',
            'takeoff_documents',
            'takeoffs',
        ];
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
