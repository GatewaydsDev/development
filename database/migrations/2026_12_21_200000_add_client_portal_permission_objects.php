<?php

use App\Support\UserLevelCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('daily_task_photos') && ! Schema::hasColumn('daily_task_photos', 'client_visible')) {
            Schema::table('daily_task_photos', function (Blueprint $table): void {
                $table->boolean('client_visible')->default(true);
                $table->boolean('is_draft')->default(false);
            });
        }

        if (! Schema::hasTable('project_client_photos')) {
            Schema::create('project_client_photos', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('path');
                $table->string('original_name')->nullable();
                $table->string('mime_type', 100)->nullable();
                $table->unsignedInteger('size')->default(0);
                $table->string('caption')->nullable();
                $table->boolean('client_visible')->default(true);
                $table->boolean('is_draft')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('project_client_inquiries')) {
            Schema::create('project_client_inquiries', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->text('body');
                $table->timestamps();
            });
        }

        UserLevelCatalog::seed();
        UserLevelCatalog::syncClientPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('project_client_inquiries');
        Schema::dropIfExists('project_client_photos');

        if (Schema::hasTable('daily_task_photos') && Schema::hasColumn('daily_task_photos', 'client_visible')) {
            Schema::table('daily_task_photos', function (Blueprint $table): void {
                $table->dropColumn(['client_visible', 'is_draft']);
            });
        }
    }
};
