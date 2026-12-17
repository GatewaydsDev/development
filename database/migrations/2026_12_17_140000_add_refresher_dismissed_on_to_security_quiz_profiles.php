<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('security_quiz_profiles', function (Blueprint $table): void {
            $table->date('refresher_dismissed_on')->nullable()->after('reset_at');
        });
    }

    public function down(): void
    {
        Schema::table('security_quiz_profiles', function (Blueprint $table): void {
            $table->dropColumn('refresher_dismissed_on');
        });
    }
};
