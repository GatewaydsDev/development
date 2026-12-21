<?php

use App\Support\UserProcedure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_270000_add_two_factor_email_to_user_emails.php --force
     */
    public function up(): void
    {
        if (! Schema::hasColumn('user_emails', 'is_two_factor')) {
            Schema::table('user_emails', function (Blueprint $table): void {
                $table->boolean('is_two_factor')->default(false);
            });
        }

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            UserProcedure::install();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_emails', 'is_two_factor')) {
            Schema::table('user_emails', function (Blueprint $table): void {
                $table->dropColumn('is_two_factor');
            });
        }
    }
};
