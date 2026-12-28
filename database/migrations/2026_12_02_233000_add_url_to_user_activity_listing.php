<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(false);
    }

    public function down(): void
    {
        $this->rewrite(true);
    }

    private function rewrite(bool $remove): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $row = DB::selectOne('SHOW CREATE VIEW `user_activity_listing`');
        $create = (string) ($row->{'Create View'} ?? '');

        if ($create === '') {
            return;
        }

        $create = preg_replace(
            '/^CREATE.*?VIEW\s+`?user_activity_listing`?\s+AS\s+/is',
            'CREATE VIEW `user_activity_listing` AS ',
            $create,
            1,
        );

        if (! is_string($create)) {
            return;
        }

        if ($remove) {
            $create = str_replace(
                [
                    '`a`.`url` AS `url`,',
                    '`ar`.`url` AS `url`,',
                ],
                '',
                $create,
            );
        } elseif (! str_contains($create, '`a`.`url`')) {
            $create = str_replace(
                [
                    '`a`.`path` AS `path`,`a`.`ip_address`',
                    '`ar`.`path` AS `path`,`ar`.`ip_address`',
                ],
                [
                    '`a`.`path` AS `path`,`a`.`url` AS `url`,`a`.`ip_address`',
                    '`ar`.`path` AS `path`,`ar`.`url` AS `url`,`ar`.`ip_address`',
                ],
                $create,
            );
        }

        DB::statement('DROP VIEW IF EXISTS `user_activity_listing`');
        DB::statement($create);
    }
};
