<?php

use App\Support\MicrosoftAccountCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_300000_fill_missing_microsoft_account_credentials.php --force
     */
    public function up(): void
    {
        MicrosoftAccountCatalog::seedDefaults();
    }

    public function down(): void
    {
        // Shared application settings stay on the catalog rows.
    }
};
