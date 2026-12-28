<?php

use Database\Seeders\SecurityQuizSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new SecurityQuizSeeder)->run();
    }

    public function down(): void
    {
        // The other questions are shared with the original seeder, so this leaves them in place.
    }
};
