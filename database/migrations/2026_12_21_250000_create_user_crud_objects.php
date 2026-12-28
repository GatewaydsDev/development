<?php

use App\Support\UserProcedure;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_250000_create_user_crud_objects.php --force
     *
     * Creates sp_manage_user and v_user_information on PostgreSQL.
     * SQLite and MySQL skip this migration.
     */
    public function up(): void
    {
        UserProcedure::install();
    }

    public function down(): void
    {
        UserProcedure::remove();
    }
};
