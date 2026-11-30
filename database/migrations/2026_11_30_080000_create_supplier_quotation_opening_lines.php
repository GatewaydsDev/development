<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_quotation_opening_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('supplier_quotation_id');
            $table->unsignedBigInteger('takeoff_opening_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('supplier_quotation_id', 'sq_line_quote_fk')->references('id')->on('supplier_quotations')->cascadeOnDelete();
            $table->foreign('takeoff_opening_id', 'sq_line_opening_fk')->references('id')->on('takeoff_openings')->cascadeOnDelete();
            $table->foreign('product_id', 'sq_line_product_fk')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('service_id', 'sq_line_service_fk')->references('id')->on('services')->nullOnDelete();
            $table->index(['supplier_quotation_id', 'takeoff_opening_id'], 'sq_line_opening_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quotation_opening_lines');
    }
};
