<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('timezone', 64)->nullable()->after('date_of_birth');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['user_management_listing', 'user_management_form'] as $name) {
            $this->addTimezoneToView($name);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['user_management_listing', 'user_management_form'] as $name) {
                $this->removeTimezoneFromView($name);
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('timezone');
        });
    }

    private function addTimezoneToView(string $name): void
    {
        $create = $this->viewSql($name);

        if ($create === null || str_contains($create, '`u`.`timezone`') || str_contains($create, 'u.timezone,')) {
            return;
        }

        $updated = preg_replace(
            '/`u`\.`company_name` AS `company_name`,/',
            '`u`.`company_name` AS `company_name`,`u`.`timezone` AS `timezone`,',
            $create,
            1,
        );

        if (! is_string($updated) || $updated === $create) {
            $updated = preg_replace(
                '/\bu\.company_name,/',
                'u.company_name, u.timezone,',
                $create,
                1,
            );
        }

        $create = is_string($updated) ? $updated : $create;

        DB::statement('DROP VIEW IF EXISTS `'.$name.'`');
        DB::statement($create);
    }

    private function removeTimezoneFromView(string $name): void
    {
        $create = $this->viewSql($name);

        if ($create === null || (! str_contains($create, '`u`.`timezone`') && ! str_contains($create, 'u.timezone'))) {
            return;
        }

        $create = str_replace(
            [
                '`u`.`company_name` AS `company_name`,`u`.`timezone` AS `timezone`,',
                '`u`.`company_name`, `u`.`timezone`,',
                'u.company_name, u.timezone,',
            ],
            [
                '`u`.`company_name` AS `company_name`,',
                '`u`.`company_name`,',
                'u.company_name,',
            ],
            $create,
        );

        DB::statement('DROP VIEW IF EXISTS `'.$name.'`');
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
