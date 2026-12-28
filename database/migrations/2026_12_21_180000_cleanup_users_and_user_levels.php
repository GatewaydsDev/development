<?php

use App\Support\UserAccountCleanup;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        UserAccountCleanup::run();
    }

    public function down(): void
    {
        // User accounts and removed levels cannot be restored from this cleanup.
    }
};
