<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_sci_standards')) {
            Schema::create('product_sci_standards', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }

        if (! Schema::hasColumn('products', 'sci_standard_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->foreignId('sci_standard_id')
                    ->nullable()
                    ->after('rf_shielding')
                    ->constrained('product_sci_standards')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'sci_standard_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('sci_standard_id');
            });
        }

        Schema::dropIfExists('product_sci_standards');
    }
};
