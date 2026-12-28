<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_catalog_images')) {
            return;
        }

        Schema::create('product_catalog_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_category_id')->constrained('product_categories')->cascadeOnDelete();
            $table->foreignId('product_subcategory_id')->constrained('product_subcategories')->cascadeOnDelete();
            $table->foreignId('manufacturer_id')->constrained('manufacturers')->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();

            $table->unique(
                ['product_category_id', 'product_subcategory_id', 'manufacturer_id'],
                'product_catalog_images_identity_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_catalog_images');
    }
};
