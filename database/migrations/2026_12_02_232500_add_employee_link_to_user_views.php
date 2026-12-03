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

        foreach (['user_management_listing', 'user_management_form'] as $name) {
            $this->addEmployeeToView($name);
        }

        DB::statement('DROP VIEW IF EXISTS `user_employee_options`');
        DB::statement(<<<'SQL'
CREATE VIEW `user_employee_options` AS
SELECT
    e.id,
    e.uuid,
    e.first_name,
    e.last_name,
    TRIM(CONCAT(e.first_name, ' ', e.last_name)) AS name,
    e.email,
    e.phone_number,
    e.job_title,
    e.department,
    e.employment_status,
    e.user_id,
    u.uuid AS linked_user_uuid,
    u.name AS linked_user_name
FROM employees e
LEFT JOIN users u ON u.id = e.user_id AND u.deleted_at IS NULL
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS `user_employee_options`');

        foreach (['user_management_listing', 'user_management_form'] as $name) {
            $this->removeEmployeeFromView($name);
        }
    }

    private function addEmployeeToView(string $name): void
    {
        $create = $this->viewSql($name);

        if ($create === null) {
            return;
        }

        if (! str_contains($create, '`employee_uuid`')) {
            $updated = str_replace(
                '`u`.`timezone` AS `timezone`,',
                '`u`.`timezone` AS `timezone`,`emp`.`uuid` AS `employee_uuid`,trim(concat(`emp`.`first_name`,\' \',`emp`.`last_name`)) AS `employee_name`,`emp`.`job_title` AS `employee_job_title`,`emp`.`employment_status` AS `employee_status`,`emp`.`email` AS `employee_email`,',
                $create,
            );
            $create = $updated;
        }

        $join = 'left join `client_companies` `cc` on((`cc`.`id` = `cu`.`client_company_id`))';

        if (! str_contains($create, '`employees` `emp`') && str_contains($create, $join)) {
            $create = str_replace(
                $join,
                $join.' left join `employees` `emp` on((`emp`.`user_id` = `u`.`id`))',
                $create,
            );
        }

        DB::statement('DROP VIEW IF EXISTS `'.$name.'`');
        DB::statement($create);
    }

    private function removeEmployeeFromView(string $name): void
    {
        $create = $this->viewSql($name);

        if ($create === null) {
            return;
        }

        $create = str_replace(
            [
                '`emp`.`uuid` AS `employee_uuid`,trim(concat(`emp`.`first_name`,\' \',`emp`.`last_name`)) AS `employee_name`,`emp`.`job_title` AS `employee_job_title`,`emp`.`employment_status` AS `employee_status`,`emp`.`email` AS `employee_email`,',
                ' left join `employees` `emp` on((`emp`.`user_id` = `u`.`id`))',
            ],
            ['', ''],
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
