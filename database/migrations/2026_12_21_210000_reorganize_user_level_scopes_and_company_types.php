<?php

use App\Support\UserLevelCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies') && ! Schema::hasColumn('companies', 'company_type')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->string('company_type', 32)->default('parent');
            });
        }

        if (Schema::hasTable('client_companies')) {
            Schema::table('client_companies', function (Blueprint $table): void {
                if (! Schema::hasColumn('client_companies', 'company_type')) {
                    $table->string('company_type', 32)->default('client');
                }

                if (! Schema::hasColumn('client_companies', 'portal_enabled')) {
                    $table->boolean('portal_enabled')->default(true);
                }
            });

            DB::table('client_companies')->whereNull('company_type')->update(['company_type' => 'client']);
        }

        if (Schema::hasTable('client_company_users')) {
            Schema::table('client_company_users', function (Blueprint $table): void {
                if (! Schema::hasColumn('client_company_users', 'can_view_progress')) {
                    $table->boolean('can_view_progress')->default(true);
                }

                if (! Schema::hasColumn('client_company_users', 'can_view_photos')) {
                    $table->boolean('can_view_photos')->default(true);
                }

                if (! Schema::hasColumn('client_company_users', 'can_view_videos')) {
                    $table->boolean('can_view_videos')->default(true);
                }
            });
        }

        UserLevelCatalog::seed();
    }

    public function down(): void
    {
        if (Schema::hasTable('client_company_users')) {
            Schema::table('client_company_users', function (Blueprint $table): void {
                foreach (['can_view_progress', 'can_view_photos', 'can_view_videos'] as $column) {
                    if (Schema::hasColumn('client_company_users', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('client_companies')) {
            Schema::table('client_companies', function (Blueprint $table): void {
                foreach (['company_type', 'portal_enabled'] as $column) {
                    if (Schema::hasColumn('client_companies', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'company_type')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropColumn('company_type');
            });
        }
    }
};
