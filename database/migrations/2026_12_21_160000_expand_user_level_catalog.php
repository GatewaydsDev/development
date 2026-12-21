<?php

use App\Support\UserLevelCatalog;
use App\Support\UserLevelConsolidation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_levels') && ! Schema::hasColumn('user_levels', 'is_active')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->boolean('is_active')->default(true)->after('scope');
            });
        }

        UserLevelConsolidation::run();
        UserLevelCatalog::seed();
    }

    public function down(): void
    {
        if (Schema::hasTable('user_levels') && Schema::hasColumn('user_levels', 'is_active')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->dropColumn('is_active');
            });
        }
    }
};
