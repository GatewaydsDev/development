<?php

use App\Support\UserLevelConsolidation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_levels') && ! Schema::hasColumn('user_levels', 'scope')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->string('scope', 20)->default('internal')->after('name');
            });
        }

        if (Schema::hasTable('user_levels') && ! Schema::hasColumn('user_levels', 'deprecated')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->boolean('deprecated')->default(false)->after('scope');
            });
        }

        if (! Schema::hasTable('user_company_memberships')) {
            Schema::create('user_company_memberships', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
                $table->foreignId('client_company_id')->nullable()->constrained('client_companies')->cascadeOnDelete();
                $table->foreignId('user_level_id')->constrained('user_levels')->cascadeOnDelete();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['user_id', 'is_active']);
            });
        }

        UserLevelConsolidation::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_company_memberships');

        if (Schema::hasTable('user_levels') && Schema::hasColumn('user_levels', 'deprecated')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->dropColumn('deprecated');
            });
        }

        if (Schema::hasTable('user_levels') && Schema::hasColumn('user_levels', 'scope')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->dropColumn('scope');
            });
        }
    }
};
