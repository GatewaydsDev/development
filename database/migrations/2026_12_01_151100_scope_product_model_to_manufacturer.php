<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique(['name']);
            $table->dropUnique(['product_model_id']);
            $table->unique(
                ['product_category_id', 'product_subcategory_id', 'manufacturer_id', 'name'],
                'products_category_model_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique('products_category_model_unique');
            $table->unique('name');
            $table->unique('product_model_id');
        });
    }
};
