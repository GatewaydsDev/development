<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('projects', function (Blueprint $table) {
                $table->unsignedBigInteger('project_manager_id')->nullable()->index();
            });

            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('project_manager_id')
                ->nullable()
                ->after('assigned_to')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropIndex(['project_manager_id']);
                $table->dropColumn('project_manager_id');

                return;
            }

            $table->dropConstrainedForeignId('project_manager_id');
        });
    }
};
