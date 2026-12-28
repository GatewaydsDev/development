<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bid_text_templates', function (Blueprint $table) {
            $table->string('category', 80)->nullable()->after('subject');
        });

        Schema::table('supplier_quotations', function (Blueprint $table) {
            $table->string('email_category', 80)->nullable()->after('pricing_notes');
        });

        DB::table('bid_text_templates')
            ->where('kind', 'supplier_quotation_email')
            ->whereNull('category')
            ->update(['category' => 'Supplier request']);

        DB::table('bid_text_templates')
            ->whereNull('category')
            ->update(['category' => '']);

        Schema::table('bid_text_templates', function (Blueprint $table) {
            $table->dropUnique(['kind', 'name']);
            $table->unique(['kind', 'category', 'name']);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS supplier_quotation_records');
        DB::statement(<<<'SQL'
CREATE VIEW supplier_quotation_records AS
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
    email_category,
    created_by,
    created_at,
    updated_at
FROM supplier_quotations
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS supplier_quotation_records');
            DB::statement(<<<'SQL'
CREATE VIEW supplier_quotation_records AS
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
SQL);
        }

        Schema::table('supplier_quotations', function (Blueprint $table) {
            $table->dropColumn('email_category');
        });

        Schema::table('bid_text_templates', function (Blueprint $table) {
            $table->dropUnique(['kind', 'category', 'name']);
            $table->unique(['kind', 'name']);
            $table->dropColumn('category');
        });
    }
};
