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

        DB::statement('DROP VIEW IF EXISTS user_activity_period');
        DB::statement(<<<'SQL'
CREATE VIEW user_activity_period AS
SELECT
    user_activity_listing.*,
    DATEDIFF(CURDATE(), DATE(user_activity_listing.occurred_at)) AS days_ago
FROM user_activity_listing
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_activity_period');
    }
};
