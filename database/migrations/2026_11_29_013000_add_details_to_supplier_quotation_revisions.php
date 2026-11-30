<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_quotation_revisions', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('label');
            $table->string('revised_by')->nullable()->after('notes');
            $table->date('revised_on')->nullable()->after('revised_by');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_quotation_revisions', function (Blueprint $table) {
            $table->dropColumn(['notes', 'revised_by', 'revised_on']);
        });
    }
};
