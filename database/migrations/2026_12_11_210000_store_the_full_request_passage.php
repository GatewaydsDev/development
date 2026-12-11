<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_request_items', function (Blueprint $table) {
            $table->index('lead_id', 'lead_request_items_lead_id_index');
        });

        Schema::table('lead_request_items', function (Blueprint $table) {
            $table->dropUnique(['lead_id', 'term']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE lead_request_items MODIFY term TEXT NOT NULL, MODIFY excerpt TEXT NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE lead_request_items MODIFY term VARCHAR(255) NOT NULL, MODIFY excerpt VARCHAR(500) NOT NULL');
        }

        Schema::table('lead_request_items', function (Blueprint $table) {
            $table->unique(['lead_id', 'term']);
            $table->dropIndex('lead_request_items_lead_id_index');
        });
    }
};
