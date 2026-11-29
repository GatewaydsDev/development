<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (['Uneven paired', 'Astragal', 'Removable mullion'] as $name) {
            $exists = DB::table('door_configurations')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('door_configurations')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('door_configurations')
            ->whereIn('name', ['Uneven paired', 'Astragal', 'Removable mullion'])
            ->delete();
    }
};
