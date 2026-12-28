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
            $table->string('company_name')->nullable()->after('job_title');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['user_management_listing', 'user_management_form'] as $name) {
            $this->addCompanyNameToView($name);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['user_management_listing', 'user_management_form'] as $name) {
                $this->removeCompanyNameFromView($name);
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('company_name');
        });
    }

    private function addCompanyNameToView(string $name): void
    {
        $create = $this->viewSql($name);

        if ($create === null || str_contains($create, '`u`.`company_name`') || str_contains($create, 'u.company_name,')) {
            return;
        }

        $updated = preg_replace(
            '/`u`\.`job_title` AS `job_title`,/',
            '`u`.`job_title` AS `job_title`,`u`.`company_name` AS `company_name`,',
            $create,
            1,
        );

        if (! is_string($updated) || $updated === $create) {
            $updated = preg_replace(
                '/\bu\.job_title,/',
                'u.job_title, u.company_name,',
                $create,
                1,
            );
        }

        $create = is_string($updated) ? $updated : $create;

        DB::statement('DROP VIEW IF EXISTS `'.$name.'`');
        DB::statement($create);
    }

    private function removeCompanyNameFromView(string $name): void
    {
        $create = $this->viewSql($name);

        if ($create === null || (! str_contains($create, '`u`.`company_name`') && ! str_contains($create, 'u.company_name'))) {
            return;
        }

        $create = str_replace(
            [
                '`u`.`job_title` AS `job_title`,`u`.`company_name` AS `company_name`,',
                '`u`.`job_title`, `u`.`company_name`,',
                'u.job_title, u.company_name,',
            ],
            [
                '`u`.`job_title` AS `job_title`,',
                '`u`.`job_title`,',
                'u.job_title,',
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
