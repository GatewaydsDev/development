<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contact_directory_email_templates') && Schema::hasColumn('contact_directory_email_templates', 'category')) {
            DB::table('contact_directory_email_templates')->update(['category' => '']);
        }

        if (Schema::hasTable('supplier_quotations') && Schema::hasColumn('supplier_quotations', 'email_category')) {
            DB::table('supplier_quotations')->update(['email_category' => null]);
        }

        if (Schema::hasTable('bid_text_templates') && Schema::hasColumn('bid_text_templates', 'category')) {
            DB::table('bid_text_templates')
                ->where('kind', 'supplier_quotation_email')
                ->update(['category' => '']);
        }
    }

    public function down(): void
    {
        // Cleared categories are not restored.
    }
};
