<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sam_gov_opportunities') || Schema::hasColumn('sam_gov_opportunities', 'scope_of_work')) {
            return;
        }

        Schema::table('sam_gov_opportunities', function (Blueprint $table): void {
            $table->longText('scope_of_work')->nullable()->after('raw_data');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sam_gov_opportunities') || ! Schema::hasColumn('sam_gov_opportunities', 'scope_of_work')) {
            return;
        }

        Schema::table('sam_gov_opportunities', function (Blueprint $table): void {
            $table->dropColumn('scope_of_work');
        });
    }
};
