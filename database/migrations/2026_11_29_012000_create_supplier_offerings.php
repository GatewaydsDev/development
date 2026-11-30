<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_directory_supplier_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contact_directory_contacts')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_directory_supplier_offerings');
    }
};
