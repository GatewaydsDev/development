<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('term');
            $table->string('group_label');
            $table->string('excerpt', 500);
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['lead_id', 'term']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_request_items');
    }
};
