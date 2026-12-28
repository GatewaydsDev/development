<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addendum_readings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('source_kind', 16);
            $table->string('source_url', 2000)->nullable();
            $table->string('document_path')->nullable();
            $table->string('document_name')->nullable();
            $table->json('keywords');
            $table->json('findings');
            $table->json('counts');
            $table->json('missing');
            $table->unsignedInteger('page_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addendum_readings');
    }
};
