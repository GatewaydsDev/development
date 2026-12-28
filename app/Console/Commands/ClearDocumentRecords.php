<?php

namespace App\Console\Commands;

use App\Support\DatabaseEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClearDocumentRecords extends Command
{
    protected $signature = 'documents:clear {--force : Delete the records without asking}';

    protected $description = 'Delete print layouts, quotations, bids, projects, and the rows that belong to them, then restart their id counters';

    /**
     * Child rows first, then the parent records. Catalogs such as statuses,
     * titles, products, contractors, and employees stay in place.
     *
     * @var list<string>
     */
    private const TABLES = [
        'quotation_contact',
        'quotation_project_price',
        'bid_project_price',
        'quotation_line_items',
        'quotation_product_fields',
        'quotation_revisions',
        'quotation_tables',
        'bid_pricing_items',
        'bid_pricings',
        'bid_scope_products',
        'bid_scopes',
        'bid_stages',
        'bid_revisions',
        'work_schedule_employees',
        'employee_work_schedules',
        'employee_project_assignments',
        'pre_bids',
        'project_contractor',
        'project_revisions',
        'project_scopes',
        'project_prices',
        'document_layout_assignments',
        'bids',
        'quotations',
        'projects',
        'print_layouts',
    ];

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Delete every print layout, quotation, bid, and project, including their related rows?')) {
            $this->info('Cleanup cancelled.');

            return self::SUCCESS;
        }

        $driver = DB::getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $this->error('This cleanup runs on MySQL or PostgreSQL so the id counters can be restarted.');

            return self::FAILURE;
        }

        $this->constraints(false);

        try {
            if (Schema::hasTable('employee_check_ins') && Schema::hasColumn('employee_check_ins', 'project_id')) {
                DB::table('employee_check_ins')->update(['project_id' => null]);
            }

            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table)) {
                    $this->warn("Skipped missing table {$table}.");

                    continue;
                }

                $count = DB::table($table)->count();
                DB::table($table)->delete();

                if ($driver === 'pgsql') {
                    $sequence = DB::selectOne("SELECT pg_get_serial_sequence(?, 'id') AS sequence", [$table]);

                    if (is_string($sequence->sequence ?? null) && $sequence->sequence !== '') {
                        DB::statement('SELECT setval(?, 1, false)', [$sequence->sequence]);
                    }
                } else {
                    DB::statement('ALTER TABLE `'.DatabaseEngine::identifier($table).'` AUTO_INCREMENT = 1');
                }

                $this->line("Cleared {$table} ({$count} rows).");
            }
        } finally {
            $this->constraints(true);
        }

        $this->newLine();
        $this->info('Cleanup finished. The next saved record in each table starts at 1.');

        return self::SUCCESS;
    }

    private function constraints(bool $enabled): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SET session_replication_role = '.($enabled ? 'origin' : 'replica'));

            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS='.($enabled ? '1' : '0'));
    }
}
