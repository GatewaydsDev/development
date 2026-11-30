<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_cross_references', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->json('compared');
            $table->json('skipped');
            $table->json('checks');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['takeoff_id', 'id'], 'takeoff_cross_reference_idx');
        });

        Schema::create('takeoff_cross_discrepancies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('cross_reference_id')->constrained('takeoff_cross_references')->cascadeOnDelete();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->string('door_number')->nullable();
            $table->string('check');
            $table->string('kind');
            $table->string('drawing_reference')->nullable();
            $table->unsignedInteger('page_number')->nullable();
            $table->foreignId('document_a_id')->nullable()->constrained('takeoff_documents')->nullOnDelete();
            $table->foreignId('document_b_id')->nullable()->constrained('takeoff_documents')->nullOnDelete();
            $table->json('source_a');
            $table->json('source_b');
            $table->text('description');
            $table->string('severity');
            $table->text('recommended_action');
            $table->string('verification_status')->default('unverified');
            $table->string('resolution_status')->default('open');
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['cross_reference_id', 'severity'], 'takeoff_cross_discrepancy_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_cross_discrepancies');
        Schema::dropIfExists('takeoff_cross_references');
    }
};
