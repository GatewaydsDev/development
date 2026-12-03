<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_level_directory');
        DB::statement(<<<'SQL'
CREATE VIEW user_level_directory AS
SELECT
    l.id,
    l.uuid,
    l.name,
    l.parent_id,
    p.uuid AS parent_uuid,
    p.name AS parent_name,
    l.permissions,
    l.mobile_permissions,
    IF(l.permissions IS NULL, 'default', 'override') AS permission_mode,
    DATE_FORMAT(l.created_at, '%m/%d/%Y') AS created_on,
    DATE_FORMAT(l.updated_at, '%m/%d/%Y') AS updated_on,
    (
        SELECT COUNT(*)
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ) AS users_count,
    (
        SELECT COUNT(*)
        FROM user_levels c
        WHERE c.parent_id = l.id
    ) AS subcategories_count,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'uuid', u.uuid,
            'name', u.name,
            'email', u.email,
            'created_on', DATE_FORMAT(u.created_at, '%m/%d/%Y')
        ))
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ), JSON_ARRAY()) AS users,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'uuid', c.uuid,
            'name', c.name,
            'permission_mode', IF(c.permissions IS NULL, 'default', 'override'),
            'users_count', (
                SELECT COUNT(*)
                FROM users cu
                WHERE cu.level_id = c.id AND cu.deleted_at IS NULL
            ),
            'created_on', DATE_FORMAT(c.created_at, '%m/%d/%Y'),
            'updated_on', DATE_FORMAT(c.updated_at, '%m/%d/%Y')
        ))
        FROM user_levels c
        WHERE c.parent_id = l.id
    ), JSON_ARRAY()) AS subcategories
FROM user_levels l
LEFT JOIN user_levels p ON p.id = l.parent_id
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_level_directory');
    }
};
