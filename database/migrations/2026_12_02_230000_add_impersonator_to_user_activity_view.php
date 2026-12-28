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

        if ($create === null || str_contains($create, 'impersonator')) {
            return;
        }

        $create = str_replace(
            "'sort_at',`recent`.`sort_at`",
            "'sort_at',`recent`.`sort_at`,'impersonator',`recent`.`impersonator`",
            $create,
        );
        $create = str_replace(
            "date_format(`a`.`occurred_at`,'%Y-%m-%d %H:%i:%s') AS `sort_at`",
            "date_format(`a`.`occurred_at`,'%Y-%m-%d %H:%i:%s') AS `sort_at`,json_unquote(json_extract(`a`.`metadata`,'$.impersonator_name')) AS `impersonator`",
            $create,
        );

        DB::statement('DROP VIEW IF EXISTS `user_management_listing`');
        DB::statement($create);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $create = $this->viewSql('user_management_listing');

        if ($create === null || ! str_contains($create, 'impersonator')) {
            return;
        }

        $create = str_replace(
            ",'impersonator',`recent`.`impersonator`",
            '',
            $create,
        );
        $create = str_replace(
            ",json_unquote(json_extract(`a`.`metadata`,'$.impersonator_name')) AS `impersonator`",
            '',
            $create,
        );

        DB::statement('DROP VIEW IF EXISTS `user_management_listing`');
        DB::statement($create);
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
