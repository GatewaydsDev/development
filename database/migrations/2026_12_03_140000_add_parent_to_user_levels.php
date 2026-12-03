<?php

use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_levels', 'parent_id')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->foreignId('parent_id')
                    ->nullable()
                    ->after('name')
                    ->constrained('user_levels')
                    ->nullOnDelete();
            });
        }

        $view = UserLevel::query()->where('name', UserLevel::CLIENT_VIEW)->first();

        if ($view && $view->parent_id === null) {
            $client = UserLevel::query()->firstOrCreate(['name' => UserLevel::CLIENT]);
            $view->forceFill(['parent_id' => $client->id])->save();
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_level_options');
        DB::statement(<<<'SQL'
CREATE VIEW user_level_options AS
SELECT
    l.id,
    l.uuid,
    l.name,
    l.parent_id,
    p.name AS parent_name,
    l.permissions,
    l.mobile_permissions,
    (
        SELECT COUNT(*)
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ) AS users_count,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'id', u.id,
            'uuid', u.uuid,
            'name', u.name,
            'email', u.email
        ))
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ), JSON_ARRAY()) AS users
FROM user_levels l
LEFT JOIN user_levels p ON p.id = l.parent_id
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS user_level_options');
            DB::statement(<<<'SQL'
CREATE VIEW user_level_options AS
SELECT
    l.id,
    l.uuid,
    l.name,
    l.permissions,
    l.mobile_permissions,
    (
        SELECT COUNT(*)
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ) AS users_count,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'id', u.id,
            'uuid', u.uuid,
            'name', u.name,
            'email', u.email
        ))
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ), JSON_ARRAY()) AS users
FROM user_levels l
SQL);
        }

        if (Schema::hasColumn('user_levels', 'parent_id')) {
            Schema::table('user_levels', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('parent_id');
            });
        }
    }
};
