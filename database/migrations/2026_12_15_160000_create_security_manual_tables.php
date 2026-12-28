<?php

use Database\Seeders\SecurityManualSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_manuals', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('version', 20);
            $table->string('summary', 500)->nullable();
            $table->longText('content');
            $table->string('role_scope', 40)->default('all');
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['title', 'version']);
            $table->index(['is_published', 'role_scope']);
        });

        Schema::create('security_manual_acknowledgments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_manual_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('acknowledged_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 1000)->nullable();
            $table->timestamps();

            $table->unique(['security_manual_id', 'user_id'], 'security_manual_ack_user_unique');
        });

        Schema::create('security_incident_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('urgency', 20)->default('medium');
            $table->foreignId('related_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->text('description');
            $table->string('status', 32)->default('open');
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'urgency']);
        });

        (new SecurityManualSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('security_incident_reports');
        Schema::dropIfExists('security_manual_acknowledgments');
        Schema::dropIfExists('security_manuals');
    }
};
