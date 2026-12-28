<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_catalog_images') || Schema::hasColumn('product_catalog_images', 'preview_path')) {
            return;
        }

        Schema::table('product_catalog_images', function (Blueprint $table): void {
            $table->string('preview_path')->nullable()->after('path');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_catalog_images') || ! Schema::hasColumn('product_catalog_images', 'preview_path')) {
            return;
        }

        Schema::table('product_catalog_images', function (Blueprint $table): void {
            $table->dropColumn('preview_path');
        });
    }
};
