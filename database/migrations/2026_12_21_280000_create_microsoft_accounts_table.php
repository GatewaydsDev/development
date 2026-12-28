<?php

use App\Support\MicrosoftAccountCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_280000_create_microsoft_accounts_table.php --force
     */
    public function up(): void
    {
        Schema::create('microsoft_accounts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('username')->unique();
            $table->string('mailbox')->nullable();
            $table->uuid('tenant_id')->nullable();
            $table->uuid('client_id')->nullable();
            $table->uuid('client_secret_id')->nullable();
            $table->text('client_secret')->nullable();
            $table->timestamps();
        });

        MicrosoftAccountCatalog::seedDefaults();
    }

    public function down(): void
    {
        Schema::dropIfExists('microsoft_accounts');
    }
};
