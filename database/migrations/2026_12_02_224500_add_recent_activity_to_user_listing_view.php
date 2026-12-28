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

        $create = $this->viewSql('user_management_listing');

        if ($create === null || str_contains($create, 'recent_activity')) {
            return;
        }

        $create = preg_replace(
            '/\s+from\s+\(\(\(\(`users`\s+`u`/i',
            ', coalesce(`activity`.`recent_activity`, json_array()) AS `recent_activity` from ((((`users` `u`',
            $create,
            1,
        ) ?? $create;

        $create = rtrim($create).$this->lateralJoin();

        DB::statement('DROP VIEW IF EXISTS `user_management_listing`');
        DB::statement($create);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $create = $this->viewSql('user_management_listing');

        if ($create === null || ! str_contains($create, 'recent_activity')) {
            return;
        }

        $join = strripos($create, 'left join lateral');

        if ($join !== false) {
            $create = rtrim(substr($create, 0, $join));
        }

        $create = preg_replace(
            '/,?\s*coalesce\(`activity`\.`recent_activity`,\s*json_array\(\)\)\s+AS\s+`recent_activity`/i',
            '',
            $create,
        ) ?? $create;

        DB::statement('DROP VIEW IF EXISTS `user_management_listing`');
        DB::statement($create);
    }

    private function lateralJoin(): string
    {
        return <<<'SQL'

LEFT JOIN LATERAL (
    SELECT COALESCE(JSON_ARRAYAGG(JSON_OBJECT(
        'event', recent.event_type,
        'label', recent.label,
        'occurred_on', recent.occurred_on,
        'sort_at', recent.sort_at
    )), JSON_ARRAY()) AS recent_activity
    FROM (
        SELECT
            a.event_type,
            COALESCE(NULLIF(a.page_name, ''), NULLIF(a.action, ''), a.event_type) AS label,
            DATE_FORMAT(a.occurred_at, '%m/%d/%Y %l:%i %p') AS occurred_on,
            DATE_FORMAT(a.occurred_at, '%Y-%m-%d %H:%i:%s') AS sort_at
        FROM user_activities a
        WHERE a.user_id = u.id
          AND (
            a.page_name IS NULL
            OR (
              a.page_name NOT LIKE '%Unread'
              AND a.page_name NOT LIKE '% Version'
              AND a.page_name NOT LIKE '%Reminders Due'
              AND a.page_name NOT LIKE '%Availability'
            )
          )
        ORDER BY a.occurred_at DESC, a.id DESC
        LIMIT 6
    ) recent
) activity ON TRUE
SQL;
    }

    private function viewSql(string $name): ?string
    {
        $row = DB::selectOne('SHOW CREATE VIEW `'.$name.'`');

        if ($row === null) {
            return null;
        }

        $create = (string) ($row->{'Create View'} ?? '');

        if ($create === '') {
            return null;
        }

        return preg_replace(
            '/^CREATE.*?VIEW\s+`?'.preg_quote($name, '/').'`?\s+AS\s+/is',
            'CREATE VIEW `'.$name.'` AS ',
            $create,
            1,
        );
    }
};
