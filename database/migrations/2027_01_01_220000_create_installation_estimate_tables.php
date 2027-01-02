<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_estimate_packages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status', 16)->default('draft');
            $table->text('notes')->nullable();
            $table->boolean('contingency_enabled')->default(false);
            $table->decimal('contingency_percent', 8, 2)->default(0);
            $table->boolean('overhead_enabled')->default(false);
            $table->decimal('overhead_percent', 8, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::create('installation_estimate_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('installation_estimate_package_id')->constrained()->cascadeOnDelete();
            $table->string('section', 32);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('payload');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->timestamps();

            $table->index(['installation_estimate_package_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_estimate_lines');
        Schema::dropIfExists('installation_estimate_packages');
    }
};
