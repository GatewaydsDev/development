<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_levels', 'sort_order')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->unsignedInteger('sort_order')->default(0);
            });
        }

        $groups = DB::table('user_levels')
            ->orderBy('name')
            ->get(['id', 'parent_id'])
            ->groupBy(fn (object $row): string => $row->parent_id === null ? 'root' : (string) $row->parent_id);

        foreach ($groups as $rows) {
            foreach ($rows->values() as $index => $row) {
                DB::table('user_levels')->where('id', $row->id)->update(['sort_order' => $index]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_levels', 'sort_order')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->dropColumn('sort_order');
            });
        }
    }
};
