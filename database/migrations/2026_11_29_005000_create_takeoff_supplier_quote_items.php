<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_supplier_quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeoff_supplier_quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['takeoff_supplier_quote_id', 'product_id'], 'takeoff_quote_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_supplier_quote_items');
    }
};
