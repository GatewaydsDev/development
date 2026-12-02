<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sam_gov_opportunities')) {
            return;
        }

        Schema::create('sam_gov_opportunities', function (Blueprint $table): void {
            $table->id();
            $table->string('notice_id')->unique();
            $table->string('title');
            $table->string('solicitation_number')->nullable();
            $table->text('full_parent_path_name')->nullable();
            $table->string('opportunity_type')->nullable();
            $table->string('base_type')->nullable();
            $table->dateTime('posted_date')->nullable();
            $table->dateTime('response_deadline')->nullable();
            $table->dateTime('archive_date')->nullable();
            $table->string('set_aside')->nullable();
            $table->string('naics_code')->nullable();
            $table->string('classification_code')->nullable();
            $table->string('place_of_performance_city')->nullable();
            $table->string('place_of_performance_state')->nullable();
            $table->string('place_of_performance_zip')->nullable();
            $table->text('ui_link')->nullable();
            $table->json('resource_links')->nullable();
            $table->json('raw_data')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->timestamps();

            $table->index('posted_date');
            $table->index('response_deadline');
            $table->index('naics_code');
            $table->index('place_of_performance_state', 'sam_gov_opportunities_pop_state_index');
            $table->index('opportunity_type');
            $table->index('last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sam_gov_opportunities');
    }
};
