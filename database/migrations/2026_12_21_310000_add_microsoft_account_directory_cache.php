<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_310000_add_microsoft_account_directory_cache.php --force
     */
    public function up(): void
    {
        Schema::table('microsoft_accounts', function (Blueprint $table): void {
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->text('last_test_message')->nullable();
            $table->json('graph_metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('microsoft_accounts', function (Blueprint $table): void {
            $table->dropColumn([
                'last_tested_at',
                'last_test_ok',
                'last_test_message',
                'graph_metadata',
            ]);
        });
    }
};
