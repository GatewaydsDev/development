<?php

use App\Support\MicrosoftAccountCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_290000_sync_microsoft_account_secrets.php --force
     */
    public function up(): void
    {
        MicrosoftAccountCatalog::seedDefaults();
    }

    public function down(): void
    {
        // Catalog rows stay in place; secrets are not removed on rollback.
    }
};
