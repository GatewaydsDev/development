<?php

use App\Support\UserProcedure;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_260000_encrypt_user_crud_information.php --force
     *
     * Encrypts user CRUD information with pgcrypto and decrypts it in v_user_information.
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
