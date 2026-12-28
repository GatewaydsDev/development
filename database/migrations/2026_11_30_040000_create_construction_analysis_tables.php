<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->foreignId('takeoff_document_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('queued');
            $table->string('mode')->nullable();
            $table->unsignedInteger('pages_total')->default(0);
            $table->unsignedInteger('pages_done')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['takeoff_document_id', 'id'], 'takeoff_analysis_run_doc_idx');
        });

        Schema::create('takeoff_document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_run_id')->constrained('takeoff_analysis_runs')->cascadeOnDelete();
            $table->foreignId('takeoff_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->string('drawing_number')->nullable();
            $table->string('sheet_title')->nullable();
            $table->string('revision_label')->nullable();
            $table->string('project_name')->nullable();
            $table->boolean('text_layer')->default(false);
            $table->boolean('scanned')->default(false);
            $table->boolean('ocr_applied')->default(false);
            $table->string('image_path')->nullable();
            $table->string('layout_path')->nullable();
            $table->json('kinds')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(['analysis_run_id', 'page_number'], 'takeoff_document_page_unique');
        });

        Schema::create('takeoff_extracted_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('analysis_run_id')->constrained('takeoff_analysis_runs')->cascadeOnDelete();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->foreignId('takeoff_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->string('drawing_number')->nullable();
            $table->string('door_number')->nullable();
            $table->string('asset_id')->nullable();
            $table->string('door_type')->nullable();
            $table->string('frame_type')->nullable();
            $table->string('material')->nullable();
            $table->string('door_material')->nullable();
            $table->string('frame_material')->nullable();
            $table->string('width')->nullable();
            $table->string('height')->nullable();
            $table->string('thickness')->nullable();
            $table->string('active_leaf')->nullable();
            $table->string('inactive_leaf')->nullable();
            $table->string('fire_rating')->nullable();
            $table->string('hardware_set')->nullable();
            $table->string('threshold')->nullable();
            $table->string('specification_section')->nullable();
            $table->text('comments')->nullable();
            $table->json('detail_references')->nullable();
            $table->json('specialty')->nullable();
            $table->text('source_text')->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('field_origins');
            $table->string('verification_status')->default('unverified');
            $table->boolean('counted')->default(false);
            $table->unsignedBigInteger('duplicate_of_id')->nullable();
            $table->timestamps();

            $table->index(['analysis_run_id', 'counted'], 'takeoff_extracted_count_idx');
            $table->index(['takeoff_id', 'door_number'], 'takeoff_extracted_door_idx');
            $table->foreign('duplicate_of_id', 'takeoff_extracted_dup_fk')
                ->references('id')
                ->on('takeoff_extracted_items')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_extracted_items');
        Schema::dropIfExists('takeoff_document_pages');
        Schema::dropIfExists('takeoff_analysis_runs');
    }
};
