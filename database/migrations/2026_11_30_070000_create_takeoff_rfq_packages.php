<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_rfq_packages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->string('package_key');
            $table->string('title');
            $table->json('questions');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['takeoff_id', 'package_key'], 'takeoff_rfq_package_idx');
        });

        Schema::create('takeoff_rfq_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('package_id')->constrained('takeoff_rfq_packages')->cascadeOnDelete();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->json('door_numbers');
            $table->json('asset_ids');
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('leaf_quantity')->nullable();
            $table->text('dimensions')->nullable();
            $table->string('material')->nullable();
            $table->string('thickness')->nullable();
            $table->string('fire_rating')->nullable();
            $table->string('hardware')->nullable();
            $table->string('frame')->nullable();
            $table->string('door_type')->nullable();
            $table->string('specialty')->nullable();
            $table->text('drawing_references')->nullable();
            $table->text('specification_references')->nullable();
            $table->json('questions');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_rfq_lines');
        Schema::dropIfExists('takeoff_rfq_packages');
    }
};
