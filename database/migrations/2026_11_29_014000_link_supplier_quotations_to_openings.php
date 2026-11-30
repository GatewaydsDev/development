<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_quotation_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('takeoff_opening_id')->constrained('takeoff_openings')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['supplier_quotation_id', 'takeoff_opening_id'], 'supplier_quote_opening_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quotation_openings');
    }
};
