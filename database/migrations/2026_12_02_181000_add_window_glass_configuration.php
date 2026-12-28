<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('window_glass_types') && ! DB::table('window_glass_types')->where('name', 'Glass Options')->exists()) {
            DB::table('window_glass_types')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => 'Glass Options',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('product_window_glass') && Schema::hasTable('window_glass_types')) {
            Schema::create('product_window_glass', function (Blueprint $table): void {
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('window_glass_type_id')->constrained('window_glass_types')->cascadeOnDelete();
            });

            Schema::table('product_window_glass', function (Blueprint $table): void {
                $table->unique(['product_id', 'window_glass_type_id'], 'product_window_glass_pair_unique');
            });
        }

        $this->copyExistingGlass();
    }

    public function down(): void
    {
        Schema::dropIfExists('product_window_glass');
    }

    private function copyExistingGlass(): void
    {
        if (! Schema::hasTable('product_window_glass') || ! Schema::hasColumn('products', 'window_glass_type_id')) {
            return;
        }

        $rows = DB::table('products')
            ->whereNotNull('window_glass_type_id')
            ->get(['id', 'window_glass_type_id']);

        foreach ($rows as $row) {
            $exists = DB::table('product_window_glass')
                ->where('product_id', $row->id)
                ->where('window_glass_type_id', $row->window_glass_type_id)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('product_window_glass')->insert([
                'product_id' => $row->id,
                'window_glass_type_id' => $row->window_glass_type_id,
            ]);
        }
    }
};
