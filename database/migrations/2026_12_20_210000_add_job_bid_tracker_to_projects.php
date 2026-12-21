<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_classes', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        $now = now();

        foreach ([
            ['slug' => 'supply_only', 'name' => 'Supply Only'],
            ['slug' => 'supply_only_budgetary', 'name' => 'Supply Only – Budgetary'],
            ['slug' => 'supply_installation', 'name' => 'Supply + Installation'],
            ['slug' => 'high_risk_specialty', 'name' => 'High-Risk Specialty'],
        ] as $class) {
            DB::table('pricing_classes')->insert([
                ...$class,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('projects', function (Blueprint $table): void {
            $table->string('job_code', 40)->nullable()->unique();
            $table->string('award_status', 30)->default('pending');
            $table->unsignedTinyInteger('probability')->nullable();
            $table->boolean('include_in_pipeline')->default(true);
            $table->unsignedInteger('assembly_count')->nullable();
            $table->text('scope_summary')->nullable();
            $table->date('bid_quote_date')->nullable();
            $table->date('next_follow_up_date')->nullable();
            $table->text('next_step')->nullable();
            $table->string('bonding_required', 10)->default('tbd');
            $table->decimal('customer_deposit_pct', 5, 2)->nullable();
            $table->text('payment_billing_plan')->nullable();
            $table->unsignedSmallInteger('lead_time_weeks_min')->nullable();
            $table->unsignedSmallInteger('lead_time_weeks_max')->nullable();
            $table->string('lead_time_notes')->nullable();

            if (DB::getDriverName() === 'sqlite') {
                $table->unsignedBigInteger('pricing_class_id')->nullable()->index();
            } else {
                $table->foreignId('pricing_class_id')->nullable()->constrained('pricing_classes')->nullOnDelete();
            }
        });

        Schema::create('project_cost_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('cost_category', 30);
            $table->string('description')->nullable();
            $table->decimal('amount', 14, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            if (DB::getDriverName() === 'sqlite') {
                $table->unsignedBigInteger('vendor_company_id')->nullable()->index();
            } else {
                $table->foreignId('vendor_company_id')->nullable()->constrained('companies')->nullOnDelete();
            }
        });

        Schema::create('project_payment_milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 20);
            $table->string('label');
            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('expected_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('project_status_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('update_type', 30);
            $table->text('body');
            $table->timestamp('recorded_at');
            $table->timestamps();

            if (DB::getDriverName() === 'sqlite') {
                $table->unsignedBigInteger('user_id')->index();
            } else {
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
            }
        });

        Schema::create('project_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('reference_type', 30);
            $table->string('label');
            $table->text('url_or_path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_references');
        Schema::dropIfExists('project_status_updates');
        Schema::dropIfExists('project_payment_milestones');
        Schema::dropIfExists('project_cost_items');

        Schema::table('projects', function (Blueprint $table): void {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropConstrainedForeignId('pricing_class_id');
            } else {
                $table->dropColumn('pricing_class_id');
            }

            $table->dropUnique(['job_code']);
            $table->dropColumn([
                'job_code',
                'award_status',
                'probability',
                'include_in_pipeline',
                'assembly_count',
                'scope_summary',
                'bid_quote_date',
                'next_follow_up_date',
                'next_step',
                'bonding_required',
                'customer_deposit_pct',
                'payment_billing_plan',
                'lead_time_weeks_min',
                'lead_time_weeks_max',
                'lead_time_notes',
            ]);
        });

        Schema::dropIfExists('pricing_classes');
    }
};
