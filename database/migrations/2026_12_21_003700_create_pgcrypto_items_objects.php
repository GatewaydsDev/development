<?php

use App\Support\PgcryptoItems;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_003700_create_pgcrypto_items_objects.php --force
     *
     * Creates item_categories, items, item_notes, sp_manage_item, and v_items_decrypted on PostgreSQL.
     * SQLite and MySQL skip this migration.
     */
    public function up(): void
    {
        PgcryptoItems::install();
    }

    public function down(): void
    {
        PgcryptoItems::remove();
    }
};
