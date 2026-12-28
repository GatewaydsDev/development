<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addendum_quotation_links', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('supplier_quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addendum_reading_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->unsignedInteger('page')->nullable();
            $table->string('location');
            $table->string('keyword')->nullable();
            $table->string('matched')->nullable();
            $table->text('excerpt');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addendum_quotation_links');
    }
};
