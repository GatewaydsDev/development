<?php

use Database\Seeders\SecurityManualSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new SecurityManualSeeder)->run();
    }

    public function down(): void
    {
        // The other manuals are shared with the original seeder, so this leaves them in place.
    }
};
