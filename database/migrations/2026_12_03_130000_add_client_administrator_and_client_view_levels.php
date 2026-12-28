<?php

use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([UserLevel::CLIENT_ADMINISTRATOR, UserLevel::CLIENT_VIEW] as $name) {
            UserLevel::clientLevel($name);
        }
    }

    public function down(): void
    {
        UserLevel::query()
            ->whereIn('name', [UserLevel::CLIENT_ADMINISTRATOR, UserLevel::CLIENT_VIEW])
            ->whereDoesntHave('users')
            ->delete();
    }
};
