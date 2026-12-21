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
        $this->addCompanyFlags('companies', 'parent');
        $this->addCompanyFlags('contact_companies', 'internal');
        $this->addCompanyFlags('client_companies', 'client');

        if (Schema::hasTable('client_companies')) {
            if (Schema::hasColumn('client_companies', 'portal_enabled') && Schema::hasColumn('client_companies', 'client_portal_enabled')) {
                DB::table('client_companies')->update([
                    'client_portal_enabled' => DB::raw('COALESCE(portal_enabled, true)'),
                    'is_client' => true,
                    'company_type' => 'client',
                ]);
            } elseif (Schema::hasColumn('client_companies', 'client_portal_enabled')) {
                DB::table('client_companies')->update([
                    'is_client' => true,
                    'company_type' => 'client',
                    'client_portal_enabled' => true,
                ]);
            }
        }

        if (Schema::hasTable('companies')) {
            DB::table('companies')->update([
                'company_type' => 'parent',
                'is_client' => false,
                'client_portal_enabled' => false,
            ]);
        }

        if (Schema::hasTable('contact_companies') && Schema::hasTable('client_companies')) {
            $clientContactIds = DB::table('client_companies')
                ->whereNotNull('contact_company_id')
                ->pluck('contact_company_id');

            if ($clientContactIds->isNotEmpty()) {
                DB::table('contact_companies')
                    ->whereIn('id', $clientContactIds)
                    ->update([
                        'company_type' => 'client',
                        'is_client' => true,
                        'client_portal_enabled' => true,
                    ]);
            }

            DB::table('contact_companies')
                ->where(function ($query): void {
                    $query->whereNull('company_type')->orWhere('company_type', '');
                })
                ->update([
                    'company_type' => 'internal',
                    'is_client' => false,
                    'client_portal_enabled' => false,
                ]);
        }

        if (Schema::hasTable('user_levels') && ! Schema::hasColumn('user_levels', 'is_deprecated')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->boolean('is_deprecated')->default(false);
            });
        }

        if (Schema::hasTable('user_levels') && Schema::hasColumn('user_levels', 'deprecated') && Schema::hasColumn('user_levels', 'is_deprecated')) {
            DB::table('user_levels')->update([
                'is_deprecated' => DB::raw('COALESCE(deprecated, false)'),
            ]);
        }

        if (! Schema::hasTable('project_user_access')) {
            Schema::create('project_user_access', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('user_id');
                $table->boolean('can_view_progress')->default(true);
                $table->boolean('can_view_photos')->default(true);
                $table->boolean('can_view_videos')->default(true);
                $table->string('source', 32)->default('staff');
                $table->timestamps();
                $table->unique(['project_id', 'user_id']);
            });
        }

        $this->backfillProjectUserAccess();
        UserLevelCatalog::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('project_user_access');

        foreach (['companies', 'contact_companies', 'client_companies'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                foreach (['is_client', 'client_portal_enabled'] as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $blueprint->dropColumn($column);
                    }
                }

                if ($table !== 'companies' && $table !== 'client_companies' && Schema::hasColumn($table, 'company_type')) {
                    $blueprint->dropColumn('company_type');
                }
            });
        }

        if (Schema::hasTable('user_levels') && Schema::hasColumn('user_levels', 'is_deprecated')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->dropColumn('is_deprecated');
            });
        }
    }

    private function addCompanyFlags(string $table, string $defaultType): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table, $defaultType): void {
            if (! Schema::hasColumn($table, 'company_type')) {
                $blueprint->string('company_type', 32)->default($defaultType);
            }

            if (! Schema::hasColumn($table, 'is_client')) {
                $blueprint->boolean('is_client')->default($defaultType === 'client');
            }

            if (! Schema::hasColumn($table, 'client_portal_enabled')) {
                $blueprint->boolean('client_portal_enabled')->default($defaultType === 'client');
            }
        });
    }

    private function backfillProjectUserAccess(): void
    {
        if (! Schema::hasTable('project_user_access')) {
            return;
        }

        if (Schema::hasTable('project_access_users')) {
            foreach (DB::table('project_access_users')->get(['project_id', 'user_id']) as $row) {
                DB::table('project_user_access')->updateOrInsert(
                    ['project_id' => $row->project_id, 'user_id' => $row->user_id],
                    [
                        'can_view_progress' => true,
                        'can_view_photos' => true,
                        'can_view_videos' => true,
                        'source' => 'staff',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
        }

        if (Schema::hasTable('project_client_users')) {
            foreach (DB::table('project_client_users')->get(['project_id', 'user_id']) as $row) {
                DB::table('project_user_access')->updateOrInsert(
                    ['project_id' => $row->project_id, 'user_id' => $row->user_id],
                    [
                        'can_view_progress' => true,
                        'can_view_photos' => true,
                        'can_view_videos' => true,
                        'source' => 'client',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
        }
    }
};
