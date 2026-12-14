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

        DB::unprepared('DROP TRIGGER IF EXISTS user_activities_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS user_activities_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS user_activity_archives_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS user_activity_archives_no_delete');

        DB::unprepared(<<<'SQL'
CREATE TRIGGER user_activities_no_update
BEFORE UPDATE ON user_activities
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'Activity audit records cannot be changed.'
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER user_activities_no_delete
BEFORE DELETE ON user_activities
FOR EACH ROW
BEGIN
    IF IFNULL(@gateway_activity_archive, 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity audit records cannot be removed.';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER user_activity_archives_no_update
BEFORE UPDATE ON user_activity_archives
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'Activity audit records cannot be changed.'
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER user_activity_archives_no_delete
BEFORE DELETE ON user_activity_archives
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'Activity audit records cannot be removed.'
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS user_activities_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS user_activities_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS user_activity_archives_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS user_activity_archives_no_delete');
    }
};
