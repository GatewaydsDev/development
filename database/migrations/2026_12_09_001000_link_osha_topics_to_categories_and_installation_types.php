<?php

use Database\Seeders\OshaSectionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('osha_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('osha_sections', function (Blueprint $table) {
            $table->foreignId('osha_category_id')
                ->nullable()
                ->after('osha_code')
                ->constrained('osha_categories')
                ->nullOnDelete();
            $table->json('installation_types')->nullable()->after('osha_category_id');
        });

        if (Schema::hasColumn('osha_sections', 'category')) {
            DB::table('osha_sections')
                ->whereNotNull('category')
                ->orderBy('id')
                ->get(['id', 'category'])
                ->each(function (object $row): void {
                    $name = trim((string) $row->category);

                    if ($name === '') {
                        return;
                    }

                    $categoryId = DB::table('osha_categories')
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                        ->value('id');

                    if (! $categoryId) {
                        $categoryId = DB::table('osha_categories')->insertGetId([
                            'uuid' => (string) Str::uuid(),
                            'name' => $name,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::table('osha_sections')
                        ->where('id', $row->id)
                        ->update(['osha_category_id' => $categoryId]);
                });

            Schema::table('osha_sections', function (Blueprint $table) {
                $table->dropIndex(['is_active', 'category']);
                $table->dropColumn('category');
            });
        }

        if (! app()->runningUnitTests()) {
            (new OshaSectionSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('osha_sections', function (Blueprint $table) {
            $table->string('category')->nullable()->after('osha_code');
        });

        DB::table('osha_sections')
            ->whereNotNull('osha_category_id')
            ->orderBy('id')
            ->get(['id', 'osha_category_id'])
            ->each(function (object $row): void {
                $name = DB::table('osha_categories')->where('id', $row->osha_category_id)->value('name');
                DB::table('osha_sections')->where('id', $row->id)->update(['category' => $name]);
            });

        Schema::table('osha_sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('osha_category_id');
            $table->dropColumn('installation_types');
            $table->index(['is_active', 'category']);
        });

        Schema::dropIfExists('osha_categories');
    }
};
