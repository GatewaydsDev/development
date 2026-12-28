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
        // User accounts cannot be restored from this cleanup.
    }
};
