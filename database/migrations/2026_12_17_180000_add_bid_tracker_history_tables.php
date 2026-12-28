<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_controls', function (Blueprint $table): void {
            $table->string('customer_company')->nullable();
            $table->string('customer_contact')->nullable();
            $table->boolean('counts_in_master_value')->default(false);
            $table->text('counts_in_master_value_note')->nullable();
            $table->decimal('est_total_direct_cost', 12, 2)->nullable();
            $table->decimal('est_gross_profit', 12, 2)->nullable();
            $table->decimal('est_gross_margin', 8, 4)->nullable();
            $table->string('deposit_required')->nullable();
            $table->json('follow_up_flags')->nullable();
            $table->json('bid_source_urls')->nullable();
            $table->json('next_step_urls')->nullable();
            $table->string('lead_time_raw')->nullable();
            $table->timestamp('last_imported_at')->nullable();
            $table->json('raw_import_payload')->nullable();
        });

        Schema::create('job_bid_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_control_id')->nullable()->constrained('project_controls')->nullOnDelete();
            $table->string('job_code')->nullable()->index();
            $table->string('version_label')->nullable();
            $table->date('quote_date')->nullable();
            $table->decimal('quoted_value', 12, 2)->nullable();
            $table->string('pricing_class')->nullable();
            $table->boolean('is_current')->default(false);
            $table->boolean('is_additive')->default(false);
            $table->text('scope_notes')->nullable();
            $table->json('source_urls')->nullable();
            $table->json('raw_import_payload')->nullable();
            $table->timestamp('last_imported_at')->nullable();
            $table->timestamps();
            $table->index(['job_code', 'version_label', 'quote_date'], 'job_bid_versions_identity');
        });

        Schema::create('job_lost_bids', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_control_id')->nullable()->constrained('project_controls')->nullOnDelete();
            $table->string('job_code')->nullable()->index();
            $table->string('project_name')->nullable();
            $table->string('customer_company')->nullable();
            $table->date('closed_date')->nullable();
            $table->decimal('bid_value', 12, 2)->nullable();
            $table->decimal('supplier_cost', 12, 2)->nullable();
            $table->text('loss_reason')->nullable();
            $table->string('competitor_info')->nullable();
            $table->text('lessons_learned')->nullable();
            $table->json('source_urls')->nullable();
            $table->json('raw_import_payload')->nullable();
            $table->timestamp('last_imported_at')->nullable();
            $table->timestamps();
            $table->index(['job_code', 'closed_date']);
        });

        Schema::create('job_on_hold_bids', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_control_id')->nullable()->constrained('project_controls')->nullOnDelete();
            $table->string('job_code')->nullable()->index();
            $table->string('project_name')->nullable();
            $table->string('customer_company')->nullable();
            $table->date('hold_date')->nullable();
            $table->date('last_contact_date')->nullable();
            $table->decimal('bid_value', 12, 2)->nullable();
            $table->text('hold_reason')->nullable();
            $table->text('reactivation_notes')->nullable();
            $table->date('next_check_in_date')->nullable();
            $table->json('source_urls')->nullable();
            $table->json('raw_import_payload')->nullable();
            $table->timestamp('last_imported_at')->nullable();
            $table->timestamps();
            $table->index(['job_code', 'hold_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_on_hold_bids');
        Schema::dropIfExists('job_lost_bids');
        Schema::dropIfExists('job_bid_versions');

        Schema::table('project_controls', function (Blueprint $table): void {
            $table->dropColumn([
                'customer_company',
                'customer_contact',
                'counts_in_master_value',
                'counts_in_master_value_note',
                'est_total_direct_cost',
                'est_gross_profit',
                'est_gross_margin',
                'deposit_required',
                'follow_up_flags',
                'bid_source_urls',
                'next_step_urls',
                'lead_time_raw',
                'last_imported_at',
                'raw_import_payload',
            ]);
        });
    }
};
