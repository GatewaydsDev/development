<?php

use App\Support\UserLevelCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        UserLevelCatalog::seed();
    }

    public function down(): void
    {
        // Client remains the category for the portal levels.
    }
};
