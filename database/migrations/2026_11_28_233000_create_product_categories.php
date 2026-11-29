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
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->string('kind');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach ([
            ['Acoustical Hollow Metal Doors', 'door', 1],
            ['Acoustical Wood Veneer Doors', 'door', 2],
            ['SCIF Compliant Hollow Metal Doors', 'door', 3],
            ['SCIF Compliant Wood Veneer Doors', 'door', 4],
            ['Door and Lock All in One Box', 'door', 5],
            ['Acoustical Windows', 'window', 6],
        ] as [$name, $kind, $sortOrder]) {
            DB::table('product_categories')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'kind' => $kind,
                'sort_order' => $sortOrder,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('product_category_id')
                ->nullable()
                ->after('product_type_id')
                ->constrained('product_categories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_category_id');
        });

        Schema::dropIfExists('product_categories');
    }
};
