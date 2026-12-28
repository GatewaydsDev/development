<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('product_door_construction')
            || ! Schema::hasTable('door_constructions')
        ) {
            return;
        }

        $metalIds = DB::table('door_constructions')
            ->where('name', 'Metal')
            ->pluck('id');

        if ($metalIds->isEmpty()) {
            return;
        }

        DB::table('product_door_construction')
            ->whereIn('door_construction_id', $metalIds)
            ->delete();
    }

    public function down(): void
    {
        // The removed product links are not restored.
    }
};
